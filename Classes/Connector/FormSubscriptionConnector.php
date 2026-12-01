<?php

declare(strict_types=1);

namespace Undkonsorten\PowermailSubscription\Connector;

use EliasHaeussler\Typo3FormConsent\Domain\Model\Consent;
use EliasHaeussler\Typo3FormConsent\Service\HashService;
use EliasHaeussler\Typo3FormConsent\Type\ConsentStateType;
use EliasHaeussler\Typo3FormConsent\Type\JsonType;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Mail\FluidEmail;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\CMS\Fluid\View\TemplatePaths;
use Undkonsorten\FormSubscription\Service\AddressSyncServiceInterface;
use Undkonsorten\FormSubscription\Service\PendingConsentServiceInterface;
use Undkonsorten\PowermailSubscription\Exception\MissingConfigurationException;

/**
 * Newsletter sign-up with double opt-in via form_consent, the address is added to
 * tt_address by form_subscription after the approval
 * (see {@see \Undkonsorten\PowermailSubscription\EventListener\AddAddressOnConsentApprovalListener}).
 *
 * Requires undkonsorten/form-subscription (and therefore eliashaeussler/typo3-form-consent).
 *
 * form_consent replays the original EXT:form form on approval to run its finishers. A powermail
 * form has no such form, so the Consent is created here directly (without original content
 * element, form_consent then skips the replay) and marked with CONSENT_IDENTIFIER as form
 * persistence identifier. Everything needed after the approval (address data, storage pid,
 * success page and mail) is stored in the Consent data; form_subscription clears it on
 * unsubscription, form_consent on dismissal.
 *
 * The Consent is stored in the folder of the addresses ("pid" of the finisher configuration), like
 * form_subscription requires it for its forms: one folder is one newsletter. Pending Consents of
 * earlier submissions for the same folder and address are expired before a new confirmation mail
 * is sent, so only the link in the newest mail works.
 *
 * Configuration: plugin.tx_powermail.settings.setup.finishers.<n>.config.formSubscription,
 * see Readme.md.
 */
#[Autoconfigure(public: true)]
final class FormSubscriptionConnector implements ConfigurableConnectorInterface
{
    public const CONSENT_IDENTIFIER = 'powermail_subscription';

    /**
     * @var array<string, mixed>
     */
    private array $settings = [];

    public function __construct(
        private readonly AddressSyncServiceInterface $addressSyncService,
        private readonly PendingConsentServiceInterface $pendingConsentService,
        private readonly HashService $hashService,
        private readonly PersistenceManagerInterface $persistenceManager,
        private readonly MailerInterface $mailer,
        private readonly ConfigurationManagerInterface $configurationManager,
        private readonly Context $context,
    ) {}

    public function setConfiguration(array $configuration): void
    {
        $this->settings = is_array($configuration['formSubscription'] ?? null) ? $configuration['formSubscription'] : [];
    }

    /**
     * @throws MissingConfigurationException
     */
    public function subscribe(
        string $email,
        string $consentText,
        array $powermailValueMarkerMap,
        array $additionalProperties = [],
        ?int $pid = null
    ): void {
        $confirmationPid = (int)($this->settings['confirmationPid'] ?? 0);
        if ($pid === null || $pid <= 0 || $confirmationPid <= 0) {
            throw new MissingConfigurationException(
                'The FormSubscriptionConnector needs "pid" and "formSubscription.confirmationPid" in the finisher configuration.',
                1795600001
            );
        }

        // Already subscribed: nothing to do, and nothing is revealed to the visitor
        if ($this->addressSyncService->addressExists($pid, $email)) {
            return;
        }

        // Only the link in the newest mail works (same newsletter = same folder)
        $this->pendingConsentService->expirePendingConsents($pid, self::CONSENT_IDENTIFIER, $email);

        // additionalProperties: tt_address column => powermail field marker
        $address = ['email' => $email];
        foreach ($additionalProperties as $column => $marker) {
            $address[(string)$column] = (string)($powermailValueMarkerMap[$marker] ?? '');
        }

        $consent = $this->createConsent($email, $consentText, $address, $pid);
        $this->persistenceManager->add($consent);
        $this->persistenceManager->persistAll();

        $this->sendConsentMail($consent, $confirmationPid);
    }

    /**
     * @param array<string, string> $address
     */
    private function createConsent(string $email, string $consentText, array $address, int $pid): Consent
    {
        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp', time());
        $approvalPeriod = (int)($this->settings['approvalPeriod'] ?? 86400);

        $consent = GeneralUtility::makeInstance(Consent::class)
            ->setEmail($email)
            ->setDate(new \DateTime('@' . $now))
            ->setData(JsonType::fromArray([
                'consentText' => $consentText,
                'address' => $address,
                'storagePid' => $pid,
                'successPid' => (int)($this->settings['successPid'] ?? 0),
                'successMail' => is_array($this->settings['successMail'] ?? null) ? $this->settings['successMail'] : [],
            ]))
            ->setFormPersistenceIdentifier(self::CONSENT_IDENTIFIER)
            // Not null: Extbase inserts null as empty string, which form_consent cannot map to a
            // JsonType when loading the Consent. No form replay on approval anyway, because the
            // original content element uid stays 0.
            ->setOriginalRequestParameters(JsonType::fromArray([]))
            ->setState(ConsentStateType::createNew())
            ->setValidUntil($approvalPeriod > 0 ? new \DateTime('@' . ($now + $approvalPeriod)) : null);
        $consent->setPid($pid);

        $consent->setValidationHash($this->hashService->generate($consent));

        return $consent;
    }

    /**
     * Same mail as the Consent finisher of form_consent (template "ConsentMail", same template
     * paths and variables), see EliasHaeussler\Typo3FormConsent\Domain\Finishers\ConsentFinisher.
     */
    private function sendConsentMail(Consent $consent, int $confirmationPid): void
    {
        $mail = GeneralUtility::makeInstance(FluidEmail::class, $this->getTemplatePaths())
            ->to(new Address($consent->getEmail()))
            ->subject((string)($this->settings['subject'] ?? 'Newsletter'))
            ->setTemplate((string)($this->settings['templateName'] ?? 'ConsentMail'))
            ->assignMultiple([
                'consent' => $consent,
                'confirmationPid' => $confirmationPid,
                'showDismissLink' => (bool)($this->settings['showDismissLink'] ?? true),
                'requireApproveVerification' => (bool)($this->settings['requireApproveVerification'] ?? true),
                'requireDismissVerification' => (bool)($this->settings['requireDismissVerification'] ?? true),
            ]);

        if (($senderAddress = (string)($this->settings['senderAddress'] ?? '')) !== '') {
            $mail->from(new Address($senderAddress, (string)($this->settings['senderName'] ?? '')));
        }
        if (($replyToAddress = (string)($this->settings['replyToAddress'] ?? '')) !== '') {
            $mail->replyTo(new Address($replyToAddress, (string)($this->settings['replyToName'] ?? '')));
        }
        if (($request = $GLOBALS['TYPO3_REQUEST'] ?? null) instanceof ServerRequestInterface) {
            $mail->setRequest($request);
        }

        $this->mailer->send($mail);
    }

    /**
     * Mail template paths of TYPO3, overridden by plugin.tx_formconsent.view and by the
     * connector settings (templateRootPaths, partialRootPaths, layoutRootPaths).
     */
    private function getTemplatePaths(): TemplatePaths
    {
        $viewConfiguration = $this->configurationManager->getConfiguration(
            ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK,
            'FormConsent',
        )['view'] ?? [];

        $configuration = array_replace_recursive(
            $GLOBALS['TYPO3_CONF_VARS']['MAIL'],
            is_array($viewConfiguration) ? $viewConfiguration : [],
            array_filter([
                'templateRootPaths' => $this->settings['templateRootPaths'] ?? null,
                'partialRootPaths' => $this->settings['partialRootPaths'] ?? null,
                'layoutRootPaths' => $this->settings['layoutRootPaths'] ?? null,
            ], 'is_array'),
        );

        $templatePaths = GeneralUtility::makeInstance(TemplatePaths::class);
        $templatePaths->setTemplateRootPaths($configuration['templateRootPaths'] ?? []);
        $templatePaths->setPartialRootPaths($configuration['partialRootPaths'] ?? []);
        $templatePaths->setLayoutRootPaths($configuration['layoutRootPaths'] ?? []);

        return $templatePaths;
    }
}

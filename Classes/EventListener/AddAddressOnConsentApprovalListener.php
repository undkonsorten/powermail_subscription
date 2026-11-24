<?php

declare(strict_types=1);

namespace Undkonsorten\PowermailSubscription\EventListener;

use EliasHaeussler\Typo3FormConsent\Event\ApproveConsentEvent;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Mail\FluidEmail;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Fluid\View\TemplatePaths;
use Undkonsorten\FormSubscription\Service\AddressSyncServiceInterface;
use Undkonsorten\PowermailSubscription\Connector\FormSubscriptionConnector;

/**
 * Adds the address of an approved powermail sign-up (see {@see FormSubscriptionConnector}) to
 * tt_address, sends the optional success mail and redirects to the optional success page.
 *
 * Runs after form_consent's own listener, which sets the response of the event to null for
 * Consents without an EXT:form form to replay.
 */
final class AddAddressOnConsentApprovalListener implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(
        private readonly AddressSyncServiceInterface $addressSyncService,
        private readonly MailerInterface $mailer,
    ) {}

    #[AsEventListener(
        identifier: 'powermailSubscriptionAddAddressOnConsentApproval',
        after: 'formConsentInvokeFinishersOnConsentApproveListener',
    )]
    public function __invoke(ApproveConsentEvent $event): void
    {
        $consent = $event->getConsent();
        if ($consent->getFormPersistenceIdentifier() !== FormSubscriptionConnector::CONSENT_IDENTIFIER) {
            return;
        }

        $data = $consent->getData()?->toArray() ?? [];
        $address = is_array($data['address'] ?? null) ? $data['address'] : [];
        $storagePid = (int)($data['storagePid'] ?? 0);
        if (($address['email'] ?? '') === '' || $storagePid <= 0) {
            return;
        }

        $result = $this->addressSyncService->addAddress($storagePid, $address, $consent->getUid());

        // Already subscribed (e.g. confirmation link clicked twice): no mail, no redirect
        if (!$result->changed) {
            return;
        }

        $this->sendSuccessMail(is_array($data['successMail'] ?? null) ? $data['successMail'] : [], (string)$address['email']);

        $successUri = $this->buildPageUri((int)($data['successPid'] ?? 0));
        if ($successUri !== null) {
            $event->setResponse(new RedirectResponse($successUri, 303));
        }
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function sendSuccessMail(array $settings, string $email): void
    {
        $templateName = (string)($settings['templateName'] ?? '');
        if ($templateName === '') {
            return;
        }

        $templatePaths = GeneralUtility::makeInstance(TemplatePaths::class);
        $templatePaths->setTemplateRootPaths(array_replace(
            $GLOBALS['TYPO3_CONF_VARS']['MAIL']['templateRootPaths'] ?? [],
            (array)($settings['templateRootPaths'] ?? []),
        ));
        $templatePaths->setPartialRootPaths(array_replace(
            $GLOBALS['TYPO3_CONF_VARS']['MAIL']['partialRootPaths'] ?? [],
            (array)($settings['partialRootPaths'] ?? []),
        ));
        $templatePaths->setLayoutRootPaths(array_replace(
            $GLOBALS['TYPO3_CONF_VARS']['MAIL']['layoutRootPaths'] ?? [],
            (array)($settings['layoutRootPaths'] ?? []),
        ));

        $mail = GeneralUtility::makeInstance(FluidEmail::class, $templatePaths)
            ->to(new Address($email))
            ->subject((string)($settings['subject'] ?? ''))
            ->setTemplate($templateName);

        if (($senderAddress = (string)($settings['senderAddress'] ?? '')) !== '') {
            $mail->from(new Address($senderAddress, (string)($settings['senderName'] ?? '')));
        }
        if (($replyToAddress = (string)($settings['replyToAddress'] ?? '')) !== '') {
            $mail->replyTo(new Address($replyToAddress, (string)($settings['replyToName'] ?? '')));
        }
        if (($request = $GLOBALS['TYPO3_REQUEST'] ?? null) instanceof ServerRequestInterface) {
            $mail->setRequest($request);
        }

        try {
            $this->mailer->send($mail);
        } catch (TransportExceptionInterface $exception) {
            // The address is added already, a failed success mail must not break the approval
            $this->logger?->error('Success mail of the powermail newsletter sign-up could not be sent.', [
                'exception' => $exception,
            ]);
        }
    }

    private function buildPageUri(int $pageUid): ?string
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $site = $request instanceof ServerRequestInterface ? $request->getAttribute('site') : null;
        if ($pageUid <= 0 || !$site instanceof Site) {
            return null;
        }

        return (string)$site->getRouter()->generateUri($pageUid);
    }
}

<?php


declare(strict_types=1);

namespace Undkonsorten\PowermailSubscription\Finisher;

use In2code\Powermail\Domain\Model\Answer;
use In2code\Powermail\Domain\Model\Field;
use In2code\Powermail\Domain\Model\Mail;
use In2code\Powermail\Finisher\AbstractFinisher;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Undkonsorten\PowermailSubscription\Connector\ConfigurableConnectorInterface;
use Undkonsorten\PowermailSubscription\Connector\ConnectorInterface;
use Undkonsorten\PowermailSubscription\Exception\FieldNotFoundException;
use Undkonsorten\PowermailSubscription\Exception\MissingSenderEmailException;

class SubscriptionFinisher extends AbstractFinisher
{

    protected ConnectorInterface $connector;

    public function initializeFinisher(): void
    {
        $this->connector = GeneralUtility::makeInstance(ConnectorInterface::class);
    }

    /**
     * @throws FieldNotFoundException
     * @throws MissingSenderEmailException
     */
    public function subscriptionFinisher(): void
    {
        $mail = $this->getMail();

        if (empty($this->configuration['subscriptionField']) || empty($this->configuration['consentField']) || empty($this->configuration['pid'])) {
            return;
        }

        $answers = $mail->getAnswersByFieldMarker();
        $userSubscription = ($answers[$this->configuration['subscriptionField']] ?? null)?->getValue();
        if (empty($userSubscription)) {
            return;
        }

        $consentText = ($answers[$this->configuration['consentField']] ?? null)?->getValue();
        if ($consentText === null) {
            $consentField = array_values(array_filter($mail->getForm()->getFields(), fn (Field $field) => $field->getMarker() === $this->configuration['consentField']))[0] ?? null;
            $consentText = $consentField?->getText();
        }
        if ($consentText === null) {
            throw new FieldNotFoundException(
                sprintf('Powermail consent text "%s" not found.', $this->configuration['consentField']),
                1774877363
            );
        }

        $pid = (int)$this->configuration['pid'];
        $email = $this->getEmailFromAnswers($mail);
        $additionalProperties = $this->configuration['additionalProperties'] ?? [];

        $powermailValueMarkerMap = array_map(
            fn (Answer $answer) => $answer->getValue(),
            $mail->getAnswersByFieldMarker(),
        );
        if(!empty($additionalProperties)) {
            foreach ($additionalProperties as $property => $field) {
                if (!array_key_exists($field, $powermailValueMarkerMap)) {
                    throw new FieldNotFoundException(
                        sprintf('Powermail field "%s" not found in submitted form.', $field),
                        1774881396
                    );
                }
            }
        }

        if ($this->connector instanceof ConfigurableConnectorInterface) {
            $this->connector->setConfiguration($this->configuration);
        }
        $this->connector->subscribe($email, $consentText, $powermailValueMarkerMap, $additionalProperties, $pid);
        $mail->setAdditionalData(['externalSubscriptionUsed' => true]);
    }

    /**
     * @throws MissingSenderEmailException
     */
    protected function getEmailFromAnswers(Mail $mail): string
    {
        foreach ($mail->getAnswers() as $answer) {
            if ($answer->getField()->isSenderEmail() && GeneralUtility::validEmail($answer->getValue())) {
                return $answer->getValue();
            }
        }

        throw new MissingSenderEmailException(
            sprintf('The form "%s" can not be used without a valid sender email. Please set sender_email in field properties.', $mail->getForm()->getTitle()),
            1774881499
        );

    }
}

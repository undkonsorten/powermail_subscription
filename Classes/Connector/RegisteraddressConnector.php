<?php

declare(strict_types=1);

namespace Undkonsorten\PowermailSubscription\Connector;

use AFM\Registeraddress\Domain\Model\Address;
use AFM\Registeraddress\Service\AddressService;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Undkonsorten\PowermailSubscription\Exception\MissingSetterException;

/**
 * @deprecated afm/registeraddress is not available for TYPO3 14. The connector still works with
 *             TYPO3 13 and registeraddress installed, use the FormSubscriptionConnector for new
 *             projects and with TYPO3 14. Will be removed in the next major version.
 */
#[Autoconfigure(public: true)]
class RegisteraddressConnector implements ConnectorInterface
{
    protected AddressService $addressService;

    public function __construct(AddressService $addressService)
    {
        $this->addressService = $addressService;
    }
public function subscribe(string $email, string $consentText, array $powermailValueMarkerMap, array $additionalProperties = [], ?int $pid = null): void
{
    $existingEmailAddress = $this->addressService->checkIfAddressExistsByPid($email, $pid);

    if ($existingEmailAddress === null) {
        $address = new Address();

        $address->setEmail($email);
        if (!empty($consentText)) {
            $address->setConsent($consentText);
        }
        $address->setPid($pid);

        $this->setAdditionalProperties($address, $additionalProperties, $powermailValueMarkerMap);

        $this->addressService->createAddress($address);
    } else {
        $this->addressService->resendOptInOrSendInformationMail($existingEmailAddress);
    }
}

    /**
     * @throws MissingSetterException
     */
    protected function setAdditionalProperties(Address $address, array $additionalProperties, array $powermailValueMarkerMap): void
    {
        foreach ($additionalProperties as $property => $field) {

            $setter = 'set' . ucfirst($property);
            if (!method_exists($address, $setter)) {
                throw new MissingSetterException(
                    sprintf('Setter "%s" does not exist on Address Model.', $setter),
                    1774881385
                );
            }

            $address->$setter($powermailValueMarkerMap[$field]);
        }
    }


}

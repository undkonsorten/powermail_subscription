<?php

declare(strict_types=1);

use AFM\Registeraddress\Service\AddressService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Undkonsorten\FormSubscription\Service\AddressSyncServiceInterface;
use Undkonsorten\PowermailSubscription\Connector\FormSubscriptionConnector;
use Undkonsorten\PowermailSubscription\Connector\RegisteraddressConnector;

/**
 * The connectors need optional packages (see "suggest" in composer.json). They are only
 * registered if their package is installed, otherwise the container could not be built.
 */
return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();
    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    // undkonsorten/form-subscription (and eliashaeussler/typo3-form-consent)
    if (interface_exists(AddressSyncServiceInterface::class)) {
        $services->set(FormSubscriptionConnector::class);
        $services->load('Undkonsorten\\PowermailSubscription\\EventListener\\', '../Classes/EventListener/*');
    }

    /**
     * afm/registeraddress, TYPO3 13 only
     *
     * @deprecated The RegisteraddressConnector will be removed in the next major version,
     *             afm/registeraddress is not available for TYPO3 14. Use the
     *             FormSubscriptionConnector instead.
     */
    if (class_exists(AddressService::class)) {
        $services->set(RegisteraddressConnector::class);
    }
};

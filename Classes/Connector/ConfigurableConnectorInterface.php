<?php

declare(strict_types=1);

namespace Undkonsorten\PowermailSubscription\Connector;

/**
 * Optional for connectors which need more settings than the arguments of
 * ConnectorInterface::subscribe(): the SubscriptionFinisher passes its complete
 * TypoScript configuration (plugin.tx_powermail.settings.setup.finishers.<n>.config)
 * before calling subscribe().
 *
 * @todo Merge into ConnectorInterface with the next major version (breaking change), e.g. when
 *       the deprecated RegisteraddressConnector is removed.
 */
interface ConfigurableConnectorInterface extends ConnectorInterface
{
    public function setConfiguration(array $configuration): void;
}

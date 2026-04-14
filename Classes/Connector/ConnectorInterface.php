<?php

namespace Undkonsorten\PowermailSubscription\Connector;

interface ConnectorInterface
{
    public function subscribe(
        string $email,
        string $consentText,
        array $powermailValueMarkerMap,
        array $additionalProperties = [],
        ?int $pid = null
    ): void;
}

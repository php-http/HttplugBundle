<?php

declare(strict_types=1);

namespace Http\HttplugBundle\ClientFactory;

use Http\Adapter\Guzzle8\Client;
use Psr\Http\Client\ClientInterface;

final class Guzzle8Factory implements ClientFactory
{
    public function createClient(array $config = []): ClientInterface
    {
        if (!class_exists('Http\Adapter\Guzzle8\Client')) {
            throw new \LogicException('To use the Guzzle8 adapter you need to install the "php-http/guzzle8-adapter" package.');
        }

        return Client::createWithConfig($config);
    }
}

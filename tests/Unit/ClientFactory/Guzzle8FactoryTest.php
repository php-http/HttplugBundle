<?php

declare(strict_types=1);

namespace Http\HttplugBundle\Tests\Unit\ClientFactory;

use Http\Adapter\Guzzle8\Client;
use Http\HttplugBundle\ClientFactory\Guzzle8Factory;
use PHPUnit\Framework\TestCase;

final class Guzzle8FactoryTest extends TestCase
{
    public function testCreateClient(): void
    {
        if (!class_exists(Client::class)) {
            $this->markTestSkipped('Guzzle8 adapter is not installed');
        }

        $factory = new Guzzle8Factory();
        $client = $factory->createClient();

        $this->assertInstanceOf(Client::class, $client);
    }
}

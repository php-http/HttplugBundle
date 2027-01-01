<?php

declare(strict_types=1);

namespace Http\HttplugBundle\Tests\Unit\DependencyInjection;

use Http\Adapter\Guzzle7\Client;
use Http\Client\Plugin\Vcr\Recorder\InMemoryRecorder;
use Http\HttplugBundle\DependencyInjection\HttplugExtension;
use Http\HttplugBundle\Tests\Resources\CustomPluginConfigurator;
use Matthias\SymfonyDependencyInjectionTest\PhpUnit\AbstractExtensionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Client\ClientInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\ResolveChildDefinitionsPass;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @author David Buchmann <mail@davidbu.ch>
 * @author Tobias Nyholm <tobias.nyholm@gmail.com>
 */
final class HttplugExtensionTest extends AbstractExtensionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->setParameter('kernel.debug', true);
    }

    protected function getContainerExtensions(): array
    {
        return [
            new HttplugExtension(),
        ];
    }

    public function testConstants(): void
    {
        self::assertSame('httplug.client', HttplugExtension::HTTPLUG_CLIENT_TAG);
    }

    public function testConfigLoadDefault(): void
    {
        $this->load();

        foreach (['client', 'psr17_request_factory', 'psr17_response_factory', 'psr17_uri_factory', 'psr17_stream_factory'] as $type) {
            $this->assertContainerBuilderHasAlias("httplug.$type", "httplug.$type.default");
        }
    }

    public function testConfigLoadClass(): void
    {
        if (!class_exists(Client::class)) {
            $this->markTestSkipped('Guzzle 7 adapter is not installed');
        }

        $this->load([
            'classes' => [
                'client' => Client::class,
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.default', Client::class);
    }

    public function testConfigLoadService(): void
    {
        $this->load([
            'main_alias' => [
                'client' => 'my_client_service',
                'psr17_request_factory' => 'my_psr17_request_factory_service',
                'psr17_response_factory' => 'my_psr17_response_factory_service',
                'psr17_uri_factory' => 'my_psr17_uri_factory_service',
                'psr17_stream_factory' => 'my_psr17_stream_factory_service',
            ],
        ]);

        foreach (['client', 'psr17_request_factory', 'psr17_response_factory', 'psr17_uri_factory', 'psr17_stream_factory'] as $type) {
            $this->assertContainerBuilderHasAlias("httplug.$type", "my_{$type}_service");
        }
    }

    public function testClientPlugins(): void
    {
        $config = [
            'clients' => [
                'acme' => [
                    'factory' => 'httplug.factory.curl',
                    'plugins' => [
                        [
                            'decoder' => [
                                'use_content_encoding' => false,
                            ],
                        ],
                        'httplug.plugin.redirect',
                        [
                            'add_host' => [
                                'host' => 'http://localhost:8000',
                            ],
                        ],
                        [
                            'add_path' => [
                                'path' => '/v1',
                            ],
                        ],
                        [
                            'base_uri' => [
                                'uri' => 'https://localhost:8000/v1',
                            ],
                        ],
                        [
                            'content_type' => [
                                'skip_detection' => true,
                            ],
                        ],
                        [
                            'header_append' => [
                                'headers' => ['X-FOO' => 'bar'],
                            ],
                        ],
                        [
                            'header_defaults' => [
                                'headers' => ['X-FOO' => 'bar'],
                            ],
                        ],
                        [
                            'header_set' => [
                                'headers' => ['X-FOO' => 'bar'],
                            ],
                        ],
                        [
                            'header_remove' => [
                                'headers' => ['X-FOO'],
                            ],
                        ],
                        [
                            'query_defaults' => [
                                'parameters' => ['locale' => 'en'],
                            ],
                        ],
                        [
                            'request_seekable_body' => [
                                'use_file_buffer' => true,
                            ],
                        ],
                        [
                            'response_seekable_body' => true,
                        ],
                        [
                            'throttle' => [
                                'name' => 'limiter.test',
                            ],
                        ],
                        [
                            'authentication' => [
                                'my_basic' => [
                                    'type' => 'basic',
                                    'username' => 'foo',
                                    'password' => 'bar',
                                ],
                            ],
                        ],
                        [
                            'cache' => [
                                'cache_pool' => 'my_cache_pool',
                            ],
                        ],
                        [
                            'error' => [
                                'only_server_exception' => true,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->load($config);

        $plugins = [
            'httplug.client.acme.plugin.decoder',
            'httplug.plugin.redirect',
            'httplug.client.acme.plugin.add_host',
            'httplug.client.acme.plugin.add_path',
            'httplug.client.acme.plugin.base_uri',
            'httplug.client.acme.plugin.content_type',
            'httplug.client.acme.plugin.header_append',
            'httplug.client.acme.plugin.header_defaults',
            'httplug.client.acme.plugin.header_set',
            'httplug.client.acme.plugin.header_remove',
            'httplug.client.acme.plugin.query_defaults',
            'httplug.client.acme.plugin.request_seekable_body',
            'httplug.client.acme.plugin.response_seekable_body',
            'httplug.client.acme.plugin.throttle',
            'httplug.client.acme.authentication.my_basic',
            'httplug.client.acme.plugin.cache',
            'httplug.client.acme.plugin.error',
        ];
        $pluginReferences = array_map(fn ($id) => new Reference($id), $plugins);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        foreach ($plugins as $id) {
            $this->assertContainerBuilderHasService($id);
        }
        $this->assertContainerBuilderHasServiceDefinitionWithArgument('httplug.client.acme', 1, $pluginReferences);
        $this->assertContainerBuilderHasService('httplug.client.mock');
    }

    public function testPluginConfiguratorConfig(): void
    {
        $config = [
            'clients' => [
                'acme' => [
                    'factory' => 'httplug.factory.curl',
                    'plugins' => [
                        [
                            'configurator' => [
                                'id' => CustomPluginConfigurator::class,
                                'config' => [
                                    'name' => 'foo',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->load($config);

        $definition = new Definition(null, [
            ['name' => 'foo'],
        ]);
        $definition->setFactory([CustomPluginConfigurator::class, 'create']);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        $this->assertContainerBuilderHasServiceDefinitionWithArgument('httplug.client.acme', 1, [
            $definition,
        ]);
        $this->assertContainerBuilderHasService('httplug.client.mock');
    }

    public function testNoProfilingWhenNotInDebugMode(): void
    {
        $this->setParameter('kernel.debug', false);
        $this->load(
            [
                'clients' => [
                    'acme' => [
                        'factory' => 'httplug.factory.curl',
                        'plugins' => ['foo'],
                    ],
                ],
            ]
        );

        $this->verifyProfilingDisabled();
    }

    public function testOverrideProfilingFormatter(): void
    {
        $this->load(
            [
                'profiling' => [
                    'formatter' => 'acme.formatter',
                ],
            ]
        );

        $def = $this->container->findDefinition('httplug.collector.formatter');
        $this->assertEquals('acme.formatter', (string) $def->getArgument(0));
    }

    public function testCachePluginConfigCacheKeyGeneratorReference(): void
    {
        $this->load([
            'plugins' => [
                'cache' => [
                    'cache_pool' => 'my_cache_pool',
                    'config' => [
                        'cache_key_generator' => 'header_cache_key_generator',
                    ],
                ],
            ],
        ]);

        $cachePlugin = $this->container->findDefinition('httplug.plugin.cache');

        $config = $cachePlugin->getArgument(2);
        $this->assertArrayHasKey('cache_key_generator', $config);
        $this->assertInstanceOf(Reference::class, $config['cache_key_generator']);
        $this->assertSame('header_cache_key_generator', (string) $config['cache_key_generator']);
    }

    public function testCachePluginConfigCacheListenersDefinition(): void
    {
        $this->load([
            'plugins' => [
                'cache' => [
                    'cache_pool' => 'my_cache_pool',
                    'config' => [
                        'cache_listeners' => [
                            'httplug.plugin.cache.listeners.add_header',
                        ],
                    ],
                ],
            ],
        ]);

        $cachePlugin = $this->container->findDefinition('httplug.plugin.cache');

        $config = $cachePlugin->getArgument(2);
        $this->assertArrayHasKey('cache_listeners', $config);
        $this->assertContainsOnlyInstancesOf(Reference::class, $config['cache_listeners']);
        $this->assertSame('httplug.plugin.cache.listeners.add_header', (string) $config['cache_listeners'][0]);
    }

    public function testRedirectPluginDefaultOptions(): void
    {
        $this->load();

        // without redirect_target, so that the plugin triggers a deprecation
        $this->assertContainerBuilderHasServiceDefinitionWithArgument('httplug.plugin.redirect', 0, [
            'preserve_header' => true,
            'use_default_for_multiple' => true,
        ]);
    }

    /**
     * @param string|string[]|null $redirectTarget
     * @param string|string[]      $expected
     */
    #[DataProvider('provideRedirectTargets')]
    public function testRedirectPluginOptions(string|array|null $redirectTarget, string|array $expected): void
    {
        $this->load([
            'plugins' => [
                'redirect' => [
                    'preserve_header' => ['Accept'],
                    'redirect_target' => $redirectTarget,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument('httplug.plugin.redirect', 0, [
            'preserve_header' => ['Accept'],
            'use_default_for_multiple' => true,
            'redirect_target' => $expected,
        ]);
    }

    /**
     * @return iterable<string, array{string|string[]|null, string|string[]}>
     */
    public static function provideRedirectTargets(): iterable
    {
        yield 'everything' => ['*', '*'];
        yield 'pattern' => ['https://example.com', 'https://example.com'];
        yield 'list of patterns' => [['https://example.com', 'https://*.example.com'], ['https://example.com', 'https://*.example.com']];
        yield 'only same origin' => [[], []];
        yield 'null means only same origin' => [null, []];
    }

    /**
     * @param array<string, mixed>|bool $globalConfig
     */
    #[DataProvider('provideGlobalRedirectPluginConfig')]
    public function testRedirectPluginOptionsOnClient(array|bool $globalConfig): void
    {
        $this->load([
            'plugins' => [
                'redirect' => $globalConfig,
            ],
            'clients' => [
                'acme' => [
                    'plugins' => [
                        ['redirect' => ['redirect_target' => []]],
                    ],
                ],
            ],
        ]);
        (new ResolveChildDefinitionsPass())->process($this->container);

        $this->assertSame([[
            'preserve_header' => true,
            'use_default_for_multiple' => true,
            'redirect_target' => [],
        ]], $this->container->getDefinition('httplug.client.acme.plugin.redirect')->getArguments());
    }

    /**
     * @return iterable<string, array{array<string, mixed>|bool}>
     */
    public static function provideGlobalRedirectPluginConfig(): iterable
    {
        yield 'global default' => [true];
        yield 'global options' => [['preserve_header' => false, 'redirect_target' => '*']];
        yield 'global plugin disabled' => [false];
    }

    #[DataProvider('provideInvalidRedirectPluginOptions')]
    public function testInvalidRedirectPluginOptions(string $option, mixed $value): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(sprintf('The redirect option "%s" must be', $option));

        $this->load(['plugins' => ['redirect' => [$option => $value]]]);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideInvalidRedirectPluginOptions(): iterable
    {
        yield 'redirect_target boolean' => ['redirect_target', false];
        yield 'redirect_target list with a boolean' => ['redirect_target', ['https://example.com', true]];
        yield 'preserve_header string' => ['preserve_header', 'Accept'];
        yield 'preserve_header list with a boolean' => ['preserve_header', ['Accept', true]];
    }

    public function testContentTypePluginAllowedOptions(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'plugins' => [
                        [
                            'content_type' => [
                                'skip_detection' => true,
                                'size_limit' => 200000,
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $cachePlugin = $this->container->findDefinition('httplug.client.acme.plugin.content_type');

        $config = $cachePlugin->getArgument(0);
        $this->assertEquals([
            'skip_detection' => true,
            'size_limit' => 200000,
        ], $config);
    }

    #[DataProvider('provideClientPluginOptions')]
    public function testClientPluginOptionsOnlyApplyToThatClient(string $plugin, array $globalConfig, array $globalOptions, array $clientConfig, array $clientOptions): void
    {
        $this->load([
            'plugins' => [$plugin => $globalConfig],
            'clients' => [
                'foo' => ['plugins' => [[$plugin => $clientConfig]]],
                'bar' => ['plugins' => [[$plugin => $globalConfig]]],
            ],
        ]);
        (new ResolveChildDefinitionsPass())->process($this->container);

        $this->assertSame([$globalOptions], $this->container->getDefinition('httplug.plugin.'.$plugin)->getArguments());
        $this->assertSame([$clientOptions], $this->container->getDefinition('httplug.client.foo.plugin.'.$plugin)->getArguments());
        $this->assertSame([$globalOptions], $this->container->getDefinition('httplug.client.bar.plugin.'.$plugin)->getArguments());
    }

    #[DataProvider('provideClientPluginOptions')]
    public function testClientPluginOptionsWithGlobalPluginDisabled(string $plugin, array $globalConfig, array $globalOptions, array $clientConfig, array $clientOptions): void
    {
        $this->load([
            'plugins' => [$plugin => false],
            'clients' => [
                'foo' => ['plugins' => [[$plugin => $clientConfig]]],
            ],
        ]);
        (new ResolveChildDefinitionsPass())->process($this->container);

        $this->assertSame([$clientOptions], $this->container->getDefinition('httplug.client.foo.plugin.'.$plugin)->getArguments());
    }

    public static function provideClientPluginOptions(): \Generator
    {
        yield 'decoder' => [
            'decoder',
            ['use_content_encoding' => true],
            ['use_content_encoding' => true],
            ['use_content_encoding' => false],
            ['use_content_encoding' => false],
        ];
        yield 'error' => [
            'error',
            ['only_server_exception' => false],
            ['only_server_exception' => false],
            ['only_server_exception' => true],
            ['only_server_exception' => true],
        ];
        yield 'retry' => [
            'retry',
            ['retry' => 1],
            ['retries' => 1],
            ['retry' => 5],
            ['retries' => 5],
        ];
    }

    #[DataProvider('provideClientLoggerFormatter')]
    public function testClientLoggerDoesNotInheritGlobalFormatter(array $clientConfig, ?Reference $expectedFormatter): void
    {
        $this->load([
            'plugins' => ['logger' => ['logger' => 'global_logger', 'formatter' => 'global_formatter']],
            'clients' => [
                'acme' => ['plugins' => [['logger' => $clientConfig]]],
            ],
        ]);
        (new ResolveChildDefinitionsPass())->process($this->container);

        $this->assertEquals(
            [new Reference('global_logger'), new Reference('global_formatter')],
            $this->container->getDefinition('httplug.plugin.logger')->getArguments()
        );
        $this->assertEquals(
            [new Reference('client_logger'), $expectedFormatter],
            $this->container->getDefinition('httplug.client.acme.plugin.logger')->getArguments()
        );
    }

    public static function provideClientLoggerFormatter(): \Generator
    {
        yield 'without formatter' => [['logger' => 'client_logger'], null];
        yield 'with formatter' => [['logger' => 'client_logger', 'formatter' => 'client_formatter'], new Reference('client_formatter')];
    }

    public function testClientLoggerUsesHttplugChannel(): void
    {
        $this->load([
            'plugins' => ['logger' => false],
            'clients' => [
                'acme' => ['plugins' => [['logger' => ['enabled' => true]]]],
            ],
        ]);

        // MonologBundle changes the logger argument before child definitions are resolved, so the definition has to be
        // complete at this point
        $definition = $this->container->getDefinition('httplug.client.acme.plugin.logger');
        $this->assertSame([['channel' => 'httplug']], $definition->getTag('monolog.logger'));
        $this->assertEquals([new Reference('logger'), null], $definition->getArguments());
        $this->assertFalse($definition->isAbstract());
    }

    public function testUsingServiceKeyForClients(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'service' => 'my_custom_client',
                ],
            ],
        ]);

        $client = $this->container->getAlias('httplug.client.acme.client');
        $this->assertEquals('my_custom_client', (string) $client);
        $this->assertFalse($client->isPublic());
    }

    private function verifyProfilingDisabled(): void
    {
        $def = $this->container->findDefinition('httplug.client');
        $this->assertTrue(is_subclass_of($def->getClass(), ClientInterface::class));
        $arguments = $def->getArguments();

        if (isset($arguments[3])) {
            $this->assertEmpty(
                $arguments[3],
                'Parameter 3 to the PluginClient must not contain any debug_plugin information when profiling is disabled'
            );
        }
    }

    public function testClientShouldHaveDefaultVisibility(): void
    {
        $this->load([
            'clients' => [
                'acme' => [],
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.acme');
    }

    public function testFlexibleClientShouldBePrivateByDefault(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'flexible_client' => true,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        $this->assertFalse($this->container->getDefinition('httplug.client.acme.flexible')->isPublic());
    }

    public function testHttpMethodsClientShouldBePrivateByDefault(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'http_methods_client' => true,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        $this->assertFalse($this->container->getDefinition('httplug.client.acme.http_methods')->isPublic());
    }

    public function testBatchClientShouldBePrivateByDefault(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'batch_client' => true,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        $this->assertFalse($this->container->getDefinition('httplug.client.acme.batch_client')->isPublic());
    }

    public function testClientCanBePublic(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'public' => true,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        $this->assertTrue($this->container->getDefinition('httplug.client.acme')->isPublic());
    }

    public function testFlexibleClientCanBePublic(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'public' => true,
                    'flexible_client' => true,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        $this->assertTrue($this->container->getDefinition('httplug.client.acme.flexible')->isPublic());
    }

    public function testHttpMethodsClientCanBePublic(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'public' => true,
                    'http_methods_client' => true,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        $this->assertTrue($this->container->getDefinition('httplug.client.acme.http_methods')->isPublic());
    }

    public function testBatchClientCanBePublic(): void
    {
        $this->load([
            'clients' => [
                'acme' => [
                    'public' => true,
                    'batch_client' => true,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('httplug.client.acme');
        $this->assertTrue($this->container->getDefinition('httplug.client.acme.batch_client')->isPublic());
    }

    public function testClientIsTaggedWithHttplugClientTag(): void
    {
        $this->load([
            'clients' => [
                'acme' => null,
            ],
        ]);

        $serviceId = 'httplug.client.acme';

        $this->assertContainerBuilderHasService($serviceId);

        $this->assertTrue($this->container->getDefinition($serviceId)->hasTag(HttplugExtension::HTTPLUG_CLIENT_TAG), sprintf(
            'Failed asserting that client with service identifier "%s" has been tagged with "%s".',
            $serviceId,
            HttplugExtension::HTTPLUG_CLIENT_TAG
        ));
    }

    #[DataProvider('provideVcrPluginConfig')]
    #[Group('vcr-plugin')]
    public function testVcrPluginConfiguration(array $config, array $services, array $arguments = []): void
    {
        if (!class_exists(InMemoryRecorder::class)) {
            $this->markTestSkipped('VCR plugin is not installed.');
        }

        $prefix = 'httplug.client.acme.vcr';
        $this->load(['clients' => ['acme' => ['plugins' => [['vcr' => $config]]]]]);
        $this->assertContainerBuilderHasService('httplug.plugin.vcr.recorder.in_memory', InMemoryRecorder::class);

        foreach ($services as $service) {
            $this->assertContainerBuilderHasService($prefix.'.'.$service);
        }

        foreach ($arguments as $id => $args) {
            foreach ($args as $index => $value) {
                $this->assertContainerBuilderHasServiceDefinitionWithArgument($prefix.'.'.$id, $index, $value);
            }
        }
    }

    #[Group('vcr-plugin')]
    public function testIsNotLoadedUnlessNeeded(): void
    {
        if (!class_exists(InMemoryRecorder::class)) {
            $this->markTestSkipped('VCR plugin is not installed.');
        }

        $this->load(['clients' => ['acme' => ['plugins' => []]]]);
        $this->assertContainerBuilderNotHasService('httplug.plugin.vcr.recorder.in_memory');
    }

    public static function provideVcrPluginConfig(): \Generator
    {
        $config = [
            'mode' => 'record',
            'recorder' => 'in_memory',
            'naming_strategy' => 'app.naming_strategy',
        ];
        yield [$config, ['record']];

        $config['mode'] = 'replay';
        yield [$config, ['replay']];

        $config['mode'] = 'replay_or_record';
        yield [$config, ['replay', 'record']];

        $config['recorder'] = 'filesystem';
        $config['fixtures_directory'] = __DIR__;
        unset($config['naming_strategy']);

        yield [$config, ['replay', 'record', 'recorder', 'naming_strategy'], ['replay' => [2 => false]]];

        $config['naming_strategy_options'] = [
            'hash_headers' => ['X-FOO'],
            'hash_body_methods' => ['PATCH'],
        ];

        yield [
            $config,
            ['replay', 'record', 'recorder', 'naming_strategy'],
            ['naming_strategy' => [$config['naming_strategy_options']]],
        ];
    }
}

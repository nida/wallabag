<?php

namespace Wallabag\Tests\Unit\Import;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wallabag\Controller\Import\ImportController;
use Wallabag\Import\ImportChain;
use Wallabag\Import\ImportCompilerPass;

class ImportCompilerPassTest extends TestCase
{
    public function testProcessNoDefinition(): void
    {
        $container = new ContainerBuilder();
        $this->process($container);

        $this->assertFalse($container->hasDefinition(ImportChain::class));
    }

    public function testProcess(): void
    {
        $container = new ContainerBuilder();
        $container
            ->register(ImportChain::class)
            ->setPublic(false)
        ;

        $container
            ->register('foo')
            ->addTag('wallabag.import', ['alias' => 'pocket'])
        ;

        $this->process($container);

        $this->assertTrue($container->hasDefinition(ImportChain::class));

        $definition = $container->getDefinition(ImportChain::class);
        $this->assertTrue($definition->hasMethodCall('addImport'));

        $calls = $definition->getMethodCalls();
        $this->assertSame('pocket', $calls[0][1][1]);
    }

    public function testProcessRemovesDisabledImporters(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('wallabag.disabled_importers', ['pinboard', ' ', 'unknown']);
        $container->register(ImportChain::class)->setPublic(false);
        $container->register(ImportController::class)->setPublic(false);

        foreach (['pinboard', 'readability'] as $alias) {
            $container->register('import.' . $alias)->addTag('wallabag.import', ['alias' => $alias]);
            $container->register('wallabag.queue.redis.' . $alias);
            $container->register('wallabag.producer.redis.' . $alias);
            $container->register('wallabag.consumer.redis.' . $alias);
            $container->register('wallabag.consumer.amqp.' . $alias);
            $container->register('old_sound_rabbit_mq.import_' . $alias . '_producer');
            $container->register('old_sound_rabbit_mq.import_' . $alias . '_consumer');
        }

        $this->process($container);

        $calls = $container->getDefinition(ImportChain::class)->getMethodCalls();
        $this->assertCount(1, $calls);
        $this->assertSame('readability', $calls[0][1][1]);

        $this->assertFalse($container->hasDefinition('import.pinboard'));
        $this->assertFalse($container->hasDefinition('wallabag.queue.redis.pinboard'));
        $this->assertFalse($container->hasDefinition('wallabag.producer.redis.pinboard'));
        $this->assertFalse($container->hasDefinition('wallabag.consumer.redis.pinboard'));
        $this->assertFalse($container->hasDefinition('wallabag.consumer.amqp.pinboard'));
        $this->assertFalse($container->hasDefinition('old_sound_rabbit_mq.import_pinboard_producer'));
        $this->assertFalse($container->hasDefinition('old_sound_rabbit_mq.import_pinboard_consumer'));

        $this->assertTrue($container->hasDefinition('import.readability'));
        $this->assertTrue($container->hasDefinition('wallabag.queue.redis.readability'));
        $this->assertTrue($container->hasDefinition('old_sound_rabbit_mq.import_readability_consumer'));

        $this->assertSame(['import_pinboard'], $container->getParameter('wallabag.import.disabled_routes'));
        $this->assertSame(['readability', 'feeds'], $container->getDefinition(ImportController::class)->getArgument('$importQueues'));
    }

    protected function process(ContainerBuilder $container): void
    {
        $repeatedPass = new ImportCompilerPass();
        $repeatedPass->process($container);
    }
}

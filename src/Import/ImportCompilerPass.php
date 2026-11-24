<?php

namespace Wallabag\Import;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Wallabag\Consumer\RabbitMQConsumerTotalProxy;
use Wallabag\Controller\Import\ImportController;

/**
 * Build the registry of importers from the `wallabag.import` tagged services and the
 * `wallabag.disabled_importers` parameter.
 *
 * A disabled importer is removed from the container: its service, its controllers, its
 * Redis and RabbitMQ queues, producers and consumers. Only the enabled importers remain.
 */
class ImportCompilerPass implements CompilerPassInterface
{
    /**
     * Importers which are not selectable by users but own a queue.
     */
    private const INTERNAL_QUEUES = ['feeds'];

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ImportChain::class)) {
            return;
        }

        $chain = $container->getDefinition(ImportChain::class);
        $disabled = $this->getDisabledAliases($container);
        $removedClasses = [];
        $removedAliases = [];
        $enabled = [];

        foreach ($container->findTaggedServiceIds('wallabag.import') as $id => $tagAttributes) {
            foreach ($tagAttributes as $attributes) {
                $alias = $attributes['alias'];

                if (\in_array($alias, $disabled, true)) {
                    $removedAliases[] = $alias;
                    $removedClasses[] = $container->getDefinition($id)->getClass() ?? $id;
                    $this->removeImporter($container, $id, $alias);

                    continue;
                }

                $enabled[] = $alias;
                $chain->addMethodCall('addImport', [new Reference($id), $alias]);
            }
        }

        $this->removeControllers($container, $removedClasses);

        $queues = array_merge($enabled, self::INTERNAL_QUEUES);

        $container->setParameter('wallabag.import.disabled_routes', array_map(static fn (string $alias) => 'import_' . $alias, $removedAliases));

        if ($container->hasDefinition(ImportController::class)) {
            $container->getDefinition(ImportController::class)->setArgument('$importQueues', $queues);
        }

        if ($container->hasDefinition(RabbitMQConsumerTotalProxy::class)) {
            $consumers = [];

            foreach ($queues as $queue) {
                if ($container->hasDefinition('old_sound_rabbit_mq.import_' . $queue . '_consumer')) {
                    $consumers[$queue] = new Reference('old_sound_rabbit_mq.import_' . $queue . '_consumer');
                }
            }

            $container->getDefinition(RabbitMQConsumerTotalProxy::class)->setArgument('$consumers', ServiceLocatorTagPass::register($container, $consumers));
        }
    }

    /**
     * @return string[]
     */
    private function getDisabledAliases(ContainerBuilder $container): array
    {
        $parameters = $container->getParameterBag()->all();
        $value = $container->resolveEnvPlaceholders($parameters['wallabag.disabled_importers'] ?? [], true);

        return array_values(array_filter(
            array_map(static fn ($alias) => trim((string) $alias), (array) $value),
            static fn (string $alias) => '' !== $alias,
        ));
    }

    private function removeImporter(ContainerBuilder $container, string $id, string $alias): void
    {
        $container->removeDefinition($id);

        foreach ([
            'wallabag.queue.redis.' . $alias,
            'wallabag.producer.redis.' . $alias,
            'wallabag.consumer.redis.' . $alias,
            'wallabag.consumer.amqp.' . $alias,
            'old_sound_rabbit_mq.import_' . $alias . '_producer',
            'old_sound_rabbit_mq.import_' . $alias . '_consumer',
        ] as $serviceId) {
            if ($container->hasDefinition($serviceId)) {
                $container->removeDefinition($serviceId);
            }
        }
    }

    /**
     * Remove the controllers which depend on a removed importer.
     *
     * @param string[] $removedClasses
     */
    private function removeControllers(ContainerBuilder $container, array $removedClasses): void
    {
        if ([] === $removedClasses) {
            return;
        }

        foreach ($container->findTaggedServiceIds('controller.service_arguments') as $id => $tags) {
            $class = $container->getDefinition($id)->getClass() ?? $id;

            if (!class_exists($class)) {
                continue;
            }

            foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getParameters() as $parameter) {
                    $type = $parameter->getType();

                    if ($type instanceof \ReflectionNamedType && \in_array($type->getName(), $removedClasses, true)) {
                        $container->removeDefinition($id);

                        continue 3;
                    }
                }
            }
        }
    }
}

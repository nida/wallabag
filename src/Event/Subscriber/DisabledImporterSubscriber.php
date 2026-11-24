<?php

namespace Wallabag\Event\Subscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

class DisabledImporterSubscriber implements EventSubscriberInterface
{
    /**
     * @param string[] $disabledRoutes Routes of the importers removed from the container
     */
    public function __construct(
        private readonly array $disabledRoutes,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // after the router (32) and the firewall (8), before the controller is resolved
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 4],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        if (\in_array($event->getRequest()->attributes->get('_route'), $this->disabledRoutes, true)) {
            throw new NotFoundHttpException('This importer is disabled.');
        }
    }
}

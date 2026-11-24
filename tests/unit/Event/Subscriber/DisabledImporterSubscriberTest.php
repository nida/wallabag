<?php

namespace Wallabag\Tests\Unit\Event\Subscriber;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Wallabag\Event\Subscriber\DisabledImporterSubscriber;

class DisabledImporterSubscriberTest extends TestCase
{
    public function testDisabledImporterRouteIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        (new DisabledImporterSubscriber(['import_pinboard']))->onKernelRequest($this->createEvent('import_pinboard'));
    }

    public function testEnabledImporterRouteIsAllowed(): void
    {
        (new DisabledImporterSubscriber(['import_pinboard']))->onKernelRequest($this->createEvent('import_delicious'));

        $this->addToAssertionCount(1);
    }

    public function testSubRequestIsIgnored(): void
    {
        (new DisabledImporterSubscriber(['import_pinboard']))->onKernelRequest($this->createEvent('import_pinboard', HttpKernelInterface::SUB_REQUEST));

        $this->addToAssertionCount(1);
    }

    private function createEvent(string $route, int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        return new RequestEvent(
            $this->createMock(HttpKernelInterface::class),
            new Request([], [], ['_route' => $route]),
            $type,
        );
    }
}

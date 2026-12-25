<?php

declare(strict_types=1);

namespace Nip\Dispatcher\Tests\Controller;

use ArrayObject;
use Modules\Frontend\Controllers\PagesController;
use Nip\Container\Container;
use Nip\Dispatcher\ActionDispatcherMiddleware;
use Nip\Dispatcher\Controller\ControllerResolver;
use Nip\Dispatcher\Dispatcher;
use Nip\Dispatcher\Exceptions\ControllerNotFoundException;
use Nip\Dispatcher\Tests\AbstractTest;
use Nip\Http\Request;
use Nip\Http\Response\Response;

class ControllerResolverTest extends AbstractTest
{
    public function testFindsTheController()
    {
        [$controller, $method] = (new ControllerResolver())->getController($this->newRequest('pages', 'index'));

        self::assertInstanceOf(PagesController::class, $controller);
        self::assertSame('index', $method);
        self::assertFalse((new ControllerResolver())->getController(new Request()));
    }

    public function testControllerCanBeAService()
    {
        $service = new PagesController(new ArrayObject(['from container']));
        $container = Container::getInstance();
        $container->set(PagesController::class, $service);

        try {
            $controller = (new ControllerResolver())->getController($this->newRequest('pages', 'index'))[0];
            self::assertSame($service, $controller);
        } finally {
            $container->remove(PagesController::class);
        }
    }

    /**
     * @dataProvider missingActions
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missingActions')]
    public function testUnknownControllersAndActionsAreNotFound(string $controller, string $action)
    {
        try {
            (new ControllerResolver())->getController($this->newRequest($controller, $action));
            self::fail('The controller was found');
        } catch (ControllerNotFoundException $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }
    }

    public static function missingActions(): array
    {
        return [
            'controller' => ['missing', 'index'],
            'action' => ['pages', 'missing'],
            'protected' => ['pages', 'hidden'],
            'constructor' => ['pages', '__construct'],
        ];
    }

    public function testDispatchWithFollowsForwards()
    {
        $dispatcher = PagesController::$dispatcher = new Dispatcher();
        $called = [];
        $caller = function (callable $controller) use (&$called) {
            $called[] = $controller[1];

            return $controller();
        };

        self::assertSame('index', $dispatcher->dispatchWith($this->newRequest('pages', 'old'), $caller));
        self::assertSame(['old', 'index'], $called);

        $this->expectExceptionMessage('Maximum number of hops');
        $dispatcher->dispatchWith($this->newRequest('pages', 'loop'), $caller);
    }

    public function testRequestIsRestoredAfterANestedOne()
    {
        $dispatcher = new Dispatcher();
        $outer = $this->newRequest('pages', 'index');
        $dispatcher->dispatchWith($outer, function () use ($dispatcher, $outer) {
            $dispatcher->dispatchWith($this->newRequest('pages', 'index'), fn () => null);
            self::assertSame($outer, $dispatcher->getRequest());
        });
    }

    public function testOneDispatcherHandlesManyRequests()
    {
        $dispatcher = new Dispatcher();
        for ($i = 0; $i < 40; $i++) {
            self::assertSame('index', $dispatcher->dispatch($this->newRequest('pages', 'index')));
        }
        self::assertCount(1, iterator_to_array($dispatcher->getCommandsCollection()));
    }

    public function testMiddlewareLeavesTheCallToTheKernel()
    {
        $middleware = new ActionDispatcherMiddleware(new Dispatcher());

        self::assertNotSame($middleware, $middleware->withControllerCaller(fn () => new Response()));
    }

    private function newRequest(string $controller, string $action): Request
    {
        $request = new Request();
        $request->setModuleName('frontend');
        $request->setControllerName($controller);
        $request->setActionName($action);

        return $request;
    }
}

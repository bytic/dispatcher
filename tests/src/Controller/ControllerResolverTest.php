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
use Nip\Dispatcher\Exceptions\ForwardException;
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

    public function testForwardIsASubRequest()
    {
        $dispatcher = PagesController::$dispatcher = new Dispatcher();
        $request = $this->newRequest('pages', 'old');
        $request->attributes->set('id', '5');

        $forwarded = $this->forward($dispatcher, $request);

        self::assertNotSame($request, $forwarded);
        self::assertSame('old', $request->getActionName());
        self::assertSame('index', $forwarded->getActionName());
        self::assertSame('5', $forwarded->attributes->get('id'));
        self::assertSame('new', $forwarded->attributes->get('from'));
        self::assertSame('index', $forwarded->attributes->get('_controller')());
    }

    public function testForwardFromASymfonyRouteStaysInTheController()
    {
        PagesController::$dispatcher = new Dispatcher();
        $request = new Request();
        try {
            (new PagesController(new ArrayObject()))->old();
            self::fail('forward() did not stop the action');
        } catch (ForwardException $exception) {
            $forwarded = $exception->createSubRequest($request, [new PagesController(new ArrayObject()), 'old']);
        }

        self::assertInstanceOf(PagesController::class, $forwarded->attributes->get('_controller')[0]);
        self::assertSame('index', $forwarded->attributes->get('_controller')[1]);
    }

    public function testEndlessForwardsStop()
    {
        $dispatcher = PagesController::$dispatcher = new Dispatcher();
        $request = $this->newRequest('pages', 'loop');

        $this->expectExceptionMessage('Maximum number of hops');
        while (true) {
            $request = $this->forward($dispatcher, $request);
        }
    }

    public function testForwardWithoutTheKernel()
    {
        $dispatcher = PagesController::$dispatcher = new Dispatcher();

        self::assertSame('index', $dispatcher->dispatch($this->newRequest('pages', 'old')));
    }

    /**
     * Does what the HTTP kernel does for a forward.
     */
    private function forward(Dispatcher $dispatcher, Request $request): Request
    {
        return $dispatcher->dispatchWith($request, function (callable $controller, $request) {
            try {
                $controller();
            } catch (ForwardException $exception) {
                return $exception->createSubRequest($request, $controller);
            }
            self::fail('The action does not forward');
        });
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

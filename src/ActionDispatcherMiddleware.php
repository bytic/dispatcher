<?php

namespace Nip\Dispatcher;

use Closure;
use Nip\Http\ServerMiddleware\Middlewares\ServerMiddlewareInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Class ActionDispatcherMiddleware
 * @package Nip\Dispatcher
 */
class ActionDispatcherMiddleware implements ServerMiddlewareInterface
{
    /**
     * The session manager.
     *
     * @var Dispatcher
     */
    protected $dispatcher;

    private ?Closure $controllerCaller = null;

    /**
     * Create a new session middleware.
     *
     * @param  Dispatcher $dispatcher
     */
    public function __construct(Dispatcher $dispatcher)
    {
        $this->dispatcher = $dispatcher;
    }

    /**
     * The HTTP kernel passes how to call a controller. Without it the dispatcher does that itself.
     *
     * @param Closure(callable, ServerRequestInterface): ResponseInterface $caller
     */
    public function withControllerCaller(Closure $caller): static
    {
        $middleware = clone $this;
        $middleware->controllerCaller = $caller;

        return $middleware;
    }

    /**
     * @inheritdoc
     * @throws \Exception
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $delegate): ResponseInterface
    {
        if ($this->controllerCaller !== null) {
            return $this->getDispatcher()->dispatchWith($request, $this->controllerCaller);
        }

        return $this->getDispatcher()->dispatch($request);
    }

    /**
     * @return Dispatcher
     */
    protected function getDispatcher(): Dispatcher
    {
        return $this->dispatcher;
    }
}

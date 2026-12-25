<?php

declare(strict_types=1);

namespace Nip\Dispatcher\Controller;

use Nip\Dispatcher\Commands\CommandFactory;
use Nip\Dispatcher\Exceptions\ControllerNotFoundException;
use Nip\Dispatcher\Exceptions\InvalidCommandException;
use Nip\Dispatcher\Resolver\ClassResolver;
use Nip\Dispatcher\Resolver\ClassResolver\NameFormatter;
use Nip\Dispatcher\Resolver\HasResolverPipelineTrait;
use Nip\Dispatcher\Resolver\Pipeline\ControllerBuilder;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ControllerResolverInterface;

/**
 * Finds the controller for the module, controller and action of a request.
 *
 * It returns [$controller, 'method'], as Symfony's own resolver does for class based controllers.
 */
class ControllerResolver implements ControllerResolverInterface
{
    use HasResolverPipelineTrait;

    public function getController(Request $request): callable|false
    {
        if (!method_exists($request, 'getControllerName') || $request->getControllerName() === null) {
            return false;
        }

        return $this->resolve($request);
    }

    /**
     * @param Request|ServerRequestInterface $request A request with ByTIC's module, controller and action
     * @param class-string|null $class The class of the controller, if the request does not name one
     * @throws ControllerNotFoundException When the controller or the action does not exist
     */
    public function resolve(Request|ServerRequestInterface $request, ?string $class = null): callable
    {
        $command = CommandFactory::createFromRequest($request);
        if ($class !== null) {
            $command->setAction([
                'instance' => ClassResolver::newController($class),
                'action' => $request->getActionName(),
            ]);
        }
        $this->getResolverPipeline(ControllerBuilder::class)->process($command);

        $controller = $command->getActionParam('instance');
        if (!is_object($controller)) {
            throw new InvalidCommandException('The request has no controller.');
        }

        $method = NameFormatter::formatActionName($command->getActionParam('action') ?: 'index');
        if (!$this->isAction($controller, $method)) {
            throw new ControllerNotFoundException(
                sprintf('Controller method [%s] not found for %s', $method, get_class($controller))
            );
        }

        return [$controller, $method];
    }

    /**
     * The name of the action can come from the URL.
     */
    private function isAction(object $controller, string $method): bool
    {
        if (str_starts_with($method, '__')) {
            return false;
        }
        if (method_exists($controller, $method)) {
            $reflection = new ReflectionMethod($controller, $method);

            return $reflection->isPublic() && $reflection->getName() === $method;
        }

        // ByTIC controllers use __call() for their helpers
        return !method_exists($controller, 'callAction') && is_callable([$controller, $method]);
    }
}

<?php

declare(strict_types=1);

namespace Nip\Dispatcher;

use Exception;
use Nip\Container\Container;
use Nip\Container\ContainerAwareTrait;
use Nip\Dispatcher\Commands\Command;
use Nip\Dispatcher\Commands\CommandFactory;
use Nip\Dispatcher\Configuration\HasConfigurationTrait;
use Nip\Dispatcher\Controller\ControllerResolver;
use Nip\Dispatcher\Exceptions\ForwardException;
use Nip\Dispatcher\Resolver\ClassResolver\NameGenerator;
use Nip\Dispatcher\Resolver\HasResolverPipelineTrait;
use Nip\Dispatcher\Resolver\Pipeline\InstanceBuilder;
use Nip\Dispatcher\Traits\HasCommandsCollection;
use Nip\Dispatcher\Traits\HasRequestTrait;
use Nip\Http\Request;
use Nip\Http\Request\PsrRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class Dispatcher.
 */
class Dispatcher
{
    use ContainerAwareTrait;
    use HasConfigurationTrait;
    use HasResolverPipelineTrait;
    use HasRequestTrait;
    use HasCommandsCollection;

    private const FORWARDS_ATTRIBUTE = '_forwards';

    private int $dispatching = 0;

    private ?ControllerResolver $controllerResolver = null;

    /**
     * Create a new controller dispatcher instance.
     *
     * @param  Container $container
     *
     *
     * @return void
     */
    public function __construct(?Container $container = null)
    {
        if ($container instanceof Container) {
            $this->setContainer($container);
        }
    }

    /**
     * @param Request|ServerRequestInterface|null $request
     * @return ResponseInterface
     * @throws Exception
     *
     * @return null|Response
     */
    public function dispatch(Request|ServerRequestInterface|null $request = null)
    {
        $this->prepare($request);

        if ($this->dispatching === 0) {
            // The limit on forwards is for one request, and long-running servers handle many
            $maxHops = $this->getCommandsCollection()->getMaxHops();
            $this->initCommandsCollection();
            $this->getCommandsCollection()->setMaxHops($maxHops);
        }
        $this->dispatching++;
        try {
            $command = CommandFactory::createFromRequest($request);

            return $this->dispatchCommand($command)->getReturn();
        } finally {
            $this->dispatching--;
        }
    }

    /**
     * Finds the controller of the request and leaves the call to the HTTP kernel, so that the
     * events, attributes and arguments of Symfony work. The kernel handles forwards too.
     *
     * @param Request|ServerRequestInterface $request
     * @param callable(callable, Request|ServerRequestInterface): mixed $caller
     * @return mixed The result of $caller
     */
    public function dispatchWith(Request|ServerRequestInterface $request, callable $caller): mixed
    {
        $previous = $this->request;
        $this->prepare($request);
        $this->controllerResolver ??= new ControllerResolver();

        try {
            return $caller($this->controllerResolver->resolve($request), $request);
        } finally {
            // This may have been a request made while handling another one
            $this->request = $previous ?? $request;
        }
    }

    /**
     * The request for the controller that an action forwards to. The HTTP kernel handles it as a
     * sub-request, as with forward() in Symfony. It keeps the parameters of the current request.
     *
     * @param callable $current The controller that forwards
     */
    public function createForwardRequest(
        ForwardException $exception,
        Request $request,
        callable $current
    ): Request {
        $hops = $request->attributes->getInt(self::FORWARDS_ATTRIBUTE) + 1;
        $maxHops = $this->getCommandsCollection()->getMaxHops();
        if ($hops > $maxHops) {
            throw new Exception(sprintf('Maximum number of hops (%d) has been reached', $maxHops));
        }

        NameGenerator::instance()->addNamespaces($this->getConfiguration()->getNamespaces());
        $forwarded = $request->duplicate();
        $exception->applyTo($forwarded);
        $forwarded->attributes->set(self::FORWARDS_ATTRIBUTE, $hops);

        $this->controllerResolver ??= new ControllerResolver();
        // A Symfony route has no ByTIC controller name, so the class itself is used
        $class = $forwarded->getControllerName() === null && is_array($current) ? get_class($current[0]) : null;
        $controller = $this->controllerResolver->resolve(new PsrRequest($forwarded, false), $class);
        $forwarded->attributes->set('_controller', $controller);

        return $forwarded;
    }

    private function prepare(Request|ServerRequestInterface|null $request): void
    {
        NameGenerator::instance()->addNamespaces($this->getConfiguration()->getNamespaces());
        if ($request) {
            $this->setRequest($request);
            if (!$this->hasContainer()) {
                $this->initContainer();
            }
            $this->getContainer()->share('request', $request);
        }
    }

    /**
     * @param $action
     * @param array $params
     * @return mixed
     * @throws Exception
     */
    public function call($action, $params = [])
    {
        $action = is_array($action) ? $action : ['controller' => $action];
        $command = CommandFactory::createFromAction($action);
        if (isset($params['_request'])) {
            $command->setRequest($params['_request']);
            unset($params['_request']);
        }
        $command->setActionParam('params', $params);
        return $this->getResolverPipeline(InstanceBuilder::class)
            ->process($command)
            ->getReturn();
    }

    /**
     * @param Request|ServerRequestInterface|null $request
     * @param array $params
     * @return
     * @throws Exception
     */
    public function callFromRequest(Request|ServerRequestInterface|null $request = null, $params = [])
    {
        $command = CommandFactory::createFromRequest($request);
        $command->setActionParam('params', $params);
        return $this->getResolverPipeline(InstanceBuilder::class)
            ->process($command)
            ->getReturn();
    }

    /**
     * @param Command $command
     * @return Command
     */
    public function dispatchCommand(Command $command)
    {
        $this->getCommandsCollection()[] = $command;

        try {
            return $this->processCommand($command);
        } catch (ForwardException $exception) {
            $exception->applyTo($this->getRequest());
            $command = CommandFactory::createFromForwardException($exception);
            $command->setRequest($this->getRequest());
            return $this->dispatchCommand($command);
        }
    }

    /**
     * @param bool $params
     * @throws ForwardException
     */
    public function throwError($params = false)
    {
        //        $this->getFrontController()->getTrace()->add($params);
        $this->forward('index', 'error', 'default');
    }

    /**
     * @return $this
     */
    public function setErrorController()
    {
        $this->getRequest()->setActionName('index');
        $this->getRequest()->setControllerName('error');
        $this->getRequest()->setModuleName('default');

        return $this;
    }

    /**
     * @param bool  $action
     * @param bool  $controller
     * @param bool  $module
     * @param array $params
     *
     * @throws ForwardException
     */
    public function forward($action = false, $controller = false, $module = false, $params = [])
    {
        throw new ForwardException($this, $action, $controller, $module, is_array($params) ? $params : []);
    }
}

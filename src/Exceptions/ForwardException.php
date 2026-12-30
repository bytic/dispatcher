<?php

namespace Nip\Dispatcher\Exceptions;

use Nip\Dispatcher\Dispatcher;
use Nip\Http\Request;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Stops the current action, to run another one instead.
 */
class ForwardException extends \Exception
{
    /**
     * @param string|false|null $action
     * @param string|false|null $controller The current one if empty
     * @param string|false|null $module The current one if empty
     */
    public function __construct(
        private ?Dispatcher $dispatcher = null,
        private $action = false,
        private $controller = false,
        private $module = false,
        private array $params = []
    ) {
        parent::__construct('Forward to another action');
    }

    /**
     * Changes the module, controller, action and parameters of a request to those of the forward.
     */
    public function applyTo(Request|ServerRequestInterface $request): void
    {
        $request->setActionName($this->action);
        if ($this->controller) {
            $request->setControllerName($this->controller);
        }
        if ($this->module) {
            $request->setModuleName($this->module);
        }
        $request->attributes->add($this->params);
    }

    /**
     * The sub-request that the HTTP kernel has to handle.
     */
    public function createSubRequest(Request $request, callable $current): Request
    {
        if ($this->dispatcher === null) {
            throw $this;
        }

        return $this->dispatcher->createForwardRequest($this, $request, $current);
    }
}

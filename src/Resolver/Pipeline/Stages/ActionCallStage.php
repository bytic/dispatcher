<?php

namespace Nip\Dispatcher\Resolver\Pipeline\Stages;

use Nip\Controllers\Controller;
use Nip\Dispatcher\Exceptions\InvalidCommandException;
use Nip\Dispatcher\Resolver\ClassResolver\NameFormatter;
use Psr\Http\Message\ResponseInterface;

/**
 * Class ClassInstanceStage
 * @package Nip\Dispatcher\Resolver\Pipeline\Stages
 */
class ActionCallStage extends AbstractStage
{
    /**
     * @return void
     * @throws \Exception
     */
    public function processCommand()
    {
        if (!$this->hasInstanceAction()) {
            throw new InvalidCommandException(
                "No valid instance for callback in dispatcher command " .
                "[" . print_r($this->getCommand(), true) . "]"
            );
        }

        // The controller may use the dispatcher again, which changes the command of this stage
        $command = $this->getCommand();
        $return = $this->invokeAction();
        $command->setReturn($return);
    }

    /**
     * @return ResponseInterface
     * @throws \Exception
     */
    protected function invokeAction()
    {
        /** @var Controller $controllerInstance */
        $controllerInstance = $this->getCommand()->getActionParam('instance');
        if (is_callable([$controllerInstance, 'setRequest'])) {
            $this->setControllerRequest($controllerInstance, $this->getCommand()->getRequest());
        }
        $action = $this->getCommand()->getActionParam('action');
        $method = NameFormatter::formatActionName($action);
        if (method_exists($controllerInstance, 'callAction')) {
            return $controllerInstance->callAction($method);
        }
        return $controllerInstance->{$method}();
    }
}

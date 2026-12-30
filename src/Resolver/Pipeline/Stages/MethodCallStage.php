<?php

namespace Nip\Dispatcher\Resolver\Pipeline\Stages;

use Nip\Controllers\Controller;
use Nip\Dispatcher\Exceptions\InvalidCommandException;
use Psr\Http\Message\ResponseInterface;

/**
 * Class MethodCallStage
 * @package Nip\Dispatcher\Resolver\Pipeline\Stages
 */
class MethodCallStage extends AbstractStage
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
        $return = $this->callMethod();
        $command->setReturn($return);
    }

    /**
     * @return ResponseInterface
     * @throws \Exception
     */
    protected function callMethod()
    {
        $command = $this->getCommand();
        /** @var Controller $controllerInstance */
        $controllerInstance = $this->getCommand()->getActionParam('instance');
        if ($this->getCommand()->hasRequest() && is_callable([$controllerInstance, 'setRequest'])) {
            $this->setControllerRequest($controllerInstance, $this->getCommand()->getRequest());
        }
        $method = $command->getActionParam('action');
        $params = $command->hasActionParam('params') ? $command->getActionParam('params') : [];
        return $controllerInstance->{$method}(...$params);
    }
}

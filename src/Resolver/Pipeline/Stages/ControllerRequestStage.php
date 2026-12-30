<?php

declare(strict_types=1);

namespace Nip\Dispatcher\Resolver\Pipeline\Stages;

/**
 * Gives the request to the controller.
 */
class ControllerRequestStage extends AbstractStage
{
    public function processCommand()
    {
        if (!$this->hasInstanceAction() || !$this->getCommand()->hasRequest()) {
            return;
        }

        $controller = $this->getCommand()->getActionParam('instance');
        if (is_callable([$controller, 'setRequest'])) {
            $this->setControllerRequest($controller, $this->getCommand()->getRequest());
        }
    }
}

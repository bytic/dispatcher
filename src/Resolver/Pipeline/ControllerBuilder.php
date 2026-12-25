<?php

declare(strict_types=1);

namespace Nip\Dispatcher\Resolver\Pipeline;

use League\Pipeline\PipelineBuilder as AbstractBuilder;
use Nip\Dispatcher\Resolver\Pipeline\Stages\ClassInstanceStage;
use Nip\Dispatcher\Resolver\Pipeline\Stages\ControllerRequestStage;
use Nip\Dispatcher\Resolver\Pipeline\Stages\ModuleControllerStage;
use Nip\Dispatcher\Resolver\Pipeline\Stages\RequestStage;
use Nip\Dispatcher\Resolver\Pipeline\Stages\ResolverCacheStage;

/**
 * Finds the controller of a command, without calling it.
 */
class ControllerBuilder extends AbstractBuilder
{
    public function __construct()
    {
        $this->add(new RequestStage());
        $this->add(new ResolverCacheStage());
        $this->add(new ModuleControllerStage());
        $this->add(new ClassInstanceStage());
        $this->add(new ControllerRequestStage());
    }
}

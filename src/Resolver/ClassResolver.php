<?php

namespace Nip\Dispatcher\Resolver;

use Nip\Container\Container;
use Nip\Controllers\Controller;
use Nip\Dispatcher\Resolver\ClassResolver\NameGenerator;
use ReflectionClass;

/**
 * Class ClassResolver
 * @package Nip\Dispatcher\Resolver
 */
class ClassResolver
{
    /**
     * @param $module
     * @param $controller
     * @return Controller
     */
    public static function resolveFromParams($module, $controller)
    {
        $classes = NameGenerator::generateClasses($module, $controller);
        return self::resolveFromClasses($classes);
    }

    /**
     * @param $controllerNames
     * @return Controller|null
     */
    public static function resolveFromClasses($controllerNames)
    {
        foreach ($controllerNames as $class) {
            if (self::validController($class)) {
                return self::newController($class);
            }
        }
        return null;
    }

    /**
     * @param $class
     * @return bool
     */
    protected static function validController($class)
    {
        return class_exists($class);
    }

    /**
     * Uses the service with the name of the class if the container has one. Other
     * controllers can have services in their constructor too.
     *
     * @param string $class
     * @return Controller
     */
    public static function newController($class)
    {
        $container = Container::getInstance();
        $constructor = (new ReflectionClass($class))->getConstructor();
        $needsArguments = $constructor !== null && $constructor->getNumberOfRequiredParameters() > 0;
        $isService = method_exists($container, 'isBound') && $container->isBound($class);

        return $needsArguments || $isService ? $container->get($class) : new $class();
    }
}

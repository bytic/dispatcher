<?php

namespace Nip\Dispatcher\Tests\Resolver\ClassResolver;

use Nip\Dispatcher\Resolver\ClassResolver\NameGenerator;
use Nip\Dispatcher\Tests\AbstractTest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Class NameGeneratorTest
 * @package Nip\Dispatcher\Tests\Resolver\ClassResolver
 */
class NameGeneratorTest extends AbstractTest
{
    /**
     * @dataProvider generateClassesData
     * @param $module
     * @param $controller
     * @param $generated
     */
    #[DataProvider('generateClassesData')]
    public function testGenerateClasses($module, $controller, $generated)
    {
        $classes = NameGenerator::generateClasses($module, $controller);

        self::assertSame($generated, $classes);
    }

    /**
     * @return array
     */
    public static function generateClassesData()
    {
        return [
            ['organizers', 'events', ['Modules\Organizers\Controllers\EventsController', 'Organizers_EventsController']]
        ];
    }
}

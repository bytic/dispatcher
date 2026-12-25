<?php

namespace Modules\Frontend\Controllers;

use ArrayObject;
use Nip\Dispatcher\Dispatcher;

class PagesController
{
    public static ?Dispatcher $dispatcher = null;

    public function __construct(public ArrayObject $service)
    {
    }

    public function index()
    {
        return 'index';
    }

    public function old()
    {
        self::$dispatcher->forward('index', false, false, ['from' => 'new']);
    }

    public function loop()
    {
        self::$dispatcher->forward('loop');
    }

    protected function hidden()
    {
        return 'hidden';
    }
}

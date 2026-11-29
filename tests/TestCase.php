<?php

namespace Jeroenpeters1986\MatomoWidget\Tests;

use Jeroenpeters1986\MatomoWidget\ServiceProvider;
use Statamic\Testing\AddonTestCase;

abstract class TestCase extends AddonTestCase
{
    protected string $addonServiceProvider = ServiceProvider::class;
}

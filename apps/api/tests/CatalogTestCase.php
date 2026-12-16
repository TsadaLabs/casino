<?php

namespace Tests;

use Tests\Traits\ReadContracts;

abstract class CatalogTestCase extends TestCase
{
    use ReadContracts {
        contractRead as public call;
    }
}

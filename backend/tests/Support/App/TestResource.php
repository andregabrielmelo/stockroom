<?php

declare(strict_types=1);

namespace tests\Support\App;

/**
 * The permission prefix of the test-only endpoints, which aren't in the domain's PermissionResource.
 */
enum TestResource: string
{
    case TestItems = 'test-items';
}

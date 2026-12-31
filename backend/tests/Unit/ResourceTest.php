<?php

declare(strict_types=1);

namespace tests\Unit;

use app\domain\users\enums\Permission;
use app\domain\users\enums\Resource;
use tests\Support\TestCase;

/**
 * Resource lists exactly the `<resource>` parts of the Permission cases, so the two
 * enums can't drift apart.
 */
final class ResourceTest extends TestCase
{
    public function testEveryPermissionsResourceIsACase(): void
    {
        $resources = array_values(array_unique(array_map(
            static fn(Permission $permission): string => explode(':', $permission->value, 2)[0],
            Permission::cases(),
        )));

        $this->assertEqualsCanonicalizing(Resource::values(), $resources);
    }
}

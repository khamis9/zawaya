<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;

/**
 * Read a `const NAME = [...] as const` string list from resources/js/lib/permissions.ts.
 *
 * @return list<string>
 */
function frontendList(string $constant): array
{
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/lib/permissions.ts');

    preg_match('/export const '.$constant.' = \[(.*?)\] as const;/s', $source, $match);
    preg_match_all("/'([a-z_.]+)'/", $match[1] ?? '', $values);

    return $values[1];
}

test('the frontend knows exactly the server permissions', function () {
    expect(frontendList('PERMISSIONS'))->toBe(PermissionName::values());
});

test('the frontend knows exactly the server roles', function () {
    $roles = array_map(fn (RoleName $role) => $role->value, RoleName::cases());

    expect(frontendList('ROLES'))->toBe($roles);
});

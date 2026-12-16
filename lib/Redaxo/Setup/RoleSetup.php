<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

use rex;
use rex_sql;

/** Rollen, deren Redakteure Seiten bearbeiten, die SEO-Prüfung aber nicht sehen. */
final class RoleSetup
{
    private const PERM = 'seo_audit[]';

    /** @return list<array{id: int, name: string}> */
    public static function missing(): array
    {
        $out = [];
        foreach (rex_sql::factory()->getArray('SELECT id, name, perms FROM ' . rex::getTable('user_role') . ' ORDER BY name') as $role) {
            if (Rules::grantPerm((string) $role['perms'], self::PERM) !== null) {
                $out[] = ['id' => (int) $role['id'], 'name' => (string) $role['name']];
            }
        }

        return $out;
    }

    public static function exists(int $roleId): bool
    {
        return rex_sql::factory()->getArray('SELECT id FROM ' . rex::getTable('user_role') . ' WHERE id = ?', [$roleId]) !== [];
    }

    /** Gibt der Rolle das Recht; andere Rechte bleiben. false, wenn nichts zu tun war. */
    public static function grant(int $roleId): bool
    {
        $role = rex_sql::factory()->getArray('SELECT perms FROM ' . rex::getTable('user_role') . ' WHERE id = ?', [$roleId])[0] ?? null;
        $perms = $role !== null ? Rules::grantPerm((string) $role['perms'], self::PERM) : null;
        if ($perms === null) {
            return false;
        }
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('user_role'));
        $sql->setWhere(['id' => $roleId]);
        $sql->setValue('perms', $perms);
        $sql->addGlobalUpdateFields();
        $sql->update();

        return true;
    }
}

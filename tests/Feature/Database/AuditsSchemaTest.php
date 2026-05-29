<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema test de `audits` (T01-N, sub-item auditoría — ADR-0015).
 *
 * `audits` NO es entidad de dominio: es infra transversal provista por
 * owen-it/laravel-auditing 14.x. No lleva operator_id (ADR-0015) ni
 * BelongsToOperator — el scope multi-tenant del audit trail se resuelve
 * en T03 poblando `tags` con operator_id, fuera del schema.
 *
 * Este test cubre solo el SCHEMA default de owen-it 14.x + el índice
 * `idx_audits_tags` que se agrega sobre `tags` (no viene por default;
 * habilita el filtrado del trail por operador en T03).
 *
 * En RED (antes del composer require + publish) la PRIMERA assertion
 * (Schema::hasTable) falla por tabla inexistente — causa inequívoca.
 * La verificación del índice está guardada detrás de hasTable para que
 * no produzca un error confuso del PRAGMA sobre una tabla ausente.
 *
 * Driver de tests = SQLite :memory:.
 */
class AuditsSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'audits';

    /**
     * Verifica la existencia de un índice POR NOMBRE (no por columna).
     * Driver-aware: PRAGMA en SQLite, SHOW INDEX en MySQL.
     */
    private function indexExists(string $table, string $indexName): bool
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            foreach (DB::select("PRAGMA index_list('{$table}')") as $index) {
                if ($index->name === $indexName) {
                    return true;
                }
            }

            return false;
        }

        return count(
            DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$indexName])
        ) > 0;
    }

    // ========================================================================
    // CAPA 1 — Estructura: tabla + columnas del schema default owen-it 14.x
    // ========================================================================

    #[Test]
    public function test_table_has_expected_columns(): void
    {
        // Precondición que define el modo de fallo del RED: sin tabla,
        // el RED falla acá ("audits debe existir como tabla").
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'audits debe existir como tabla'
        );

        // Set EXPLÍCITO del schema default de owen-it 14.x.
        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'id',
                'user_type',
                'user_id',
                'event',
                'auditable_type',
                'auditable_id',
                'old_values',
                'new_values',
                'url',
                'ip_address',
                'user_agent',
                'tags',
                'created_at',
                'updated_at',
            ]),
            'faltan columnas del schema default owen-it 14.x en audits'
        );
    }

    // ========================================================================
    // CAPA 2 — Índice idx_audits_tags (agregado en T01-N, no viene default)
    // ========================================================================

    #[Test]
    public function test_idx_audits_tags_index_exists(): void
    {
        // Guard detrás de hasTable: en RED el fallo es "tabla inexistente",
        // no un error del PRAGMA sobre una tabla ausente. Y la assertion
        // del índice NO puede pasar sin la tabla.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'audits debe existir como tabla'
        );

        $this->assertTrue(
            $this->indexExists(self::TABLE, 'idx_audits_tags'),
            'debe existir el índice idx_audits_tags sobre audits (ADR-0015)'
        );
    }
}

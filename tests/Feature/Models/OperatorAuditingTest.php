<?php

namespace Tests\Feature\Models;

use App\Models\Operator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auditoría del modelo Operator (T03 ciclo #1b — ADR-0015).
 *
 * Operator es la raíz del tenant: lleva el trait Auditable de owen-it y su
 * generateTags() devuelve su PROPIO id como tag (alimenta idx_audits_tags,
 * que habilita filtrar el trail por operador).
 *
 * El conteo se afirma consultando la tabla `audits` DIRECTAMENTE con
 * DB::table (no vía la relación $operator->audits()): en RED, con el trait
 * ausente, la relación no existiría y el test fallaría por
 * "method audits() not found" en vez de por "0 rows en audits" —
 * enmascarando la causa real. Consultando la tabla, el RED falla por el
 * conteo (0), que es la causa esperada: trait Auditable no aplicado.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 */
class OperatorAuditingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function genera_un_audit_created_al_crear_un_operator(): void
    {
        $operator = Operator::create([
            'business_name' => 'Operador auditado',
            'cuit' => '30-71234599-0',
        ]);

        $audits = DB::table('audits')
            ->where('auditable_type', Operator::class)
            ->where('auditable_id', $operator->id)
            ->get();

        $this->assertCount(
            1,
            $audits,
            'crear un Operator debe generar exactamente 1 audit (trait Auditable)'
        );

        $audit = $audits->first();

        $this->assertSame(
            'created',
            $audit->event,
            "el audit debe registrar el evento 'created'"
        );
    }

    #[Test]
    public function el_audit_taggea_con_el_id_del_operator(): void
    {
        $operator = Operator::create([
            'business_name' => 'Operador con tag',
            'cuit' => '30-71234598-2',
        ]);

        $audit = DB::table('audits')
            ->where('auditable_type', Operator::class)
            ->where('auditable_id', $operator->id)
            ->first();

        $this->assertNotNull(
            $audit,
            'debe existir un audit para el Operator recién creado'
        );

        $this->assertStringContainsString(
            (string) $operator->id,
            (string) $audit->tags,
            'tags del audit debe contener el id del Operator (scope multi-tenant)'
        );
    }
}

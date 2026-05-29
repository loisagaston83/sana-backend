<?php

namespace Tests\Feature\Models;

use App\Models\ResidueType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auditoría del modelo ResidueType (T03 ciclo #5 — ADR-0015).
 *
 * ResidueType es un catálogo GLOBAL (no hijo de tenant): igual que Operator,
 * override auditOperatorScopeId()→id, por lo que el tag del audit es su PROPIO
 * id. NO usa operator_id (no lo tiene).
 *
 * El conteo se afirma consultando `audits` DIRECTAMENTE con DB::table (no vía
 * ->audits()): en RED, sin el trait, la relación no existiría y fallaría por
 * "method audits() not found" enmascarando la causa real.
 *
 * Driver de tests = SQLite :memory:. audit.console activo en TestCase.
 */
class ResidueTypeAuditingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function audita_al_crear(): void
    {
        $residueType = ResidueType::factory()->create();

        $audits = DB::table('audits')
            ->where('auditable_type', ResidueType::class)
            ->where('auditable_id', $residueType->id)
            ->get();

        $this->assertCount(1, $audits, 'crear un ResidueType debe generar exactamente 1 audit (trait Auditable)');
        $this->assertSame('created', $audits->first()->event, "el audit debe registrar el evento 'created'");
    }

    #[Test]
    public function audita_al_actualizar(): void
    {
        $residueType = ResidueType::factory()->create();

        $residueType->update(['name' => 'Nombre actualizado']);

        $audits = DB::table('audits')
            ->where('auditable_type', ResidueType::class)
            ->where('auditable_id', $residueType->id)
            ->get();

        $this->assertCount(2, $audits, 'crear + actualizar debe generar 2 audits');
        $this->assertTrue(
            $audits->contains('event', 'updated'),
            'debe existir un audit con evento updated'
        );
    }

    #[Test]
    public function tag_de_auditoria_es_id_propio(): void
    {
        $residueType = ResidueType::factory()->create();

        $audit = DB::table('audits')
            ->where('auditable_type', ResidueType::class)
            ->where('auditable_id', $residueType->id)
            ->first();

        $this->assertNotNull($audit, 'debe existir un audit para el ResidueType recién creado');

        // ASSERTION FUERTE: el tag debe ser EXACTAMENTE el id propio. ResidueType
        // es global y NO tiene operator_id; si faltara el override
        // auditOperatorScopeId()→id, el default de BaseAuditableModel devolvería
        // operator_id = null → tag '' → este assertSame falla. Valida el override.
        $this->assertSame(
            (string) $residueType->id,
            (string) $audit->tags,
            'el tag del audit debe ser exactamente el id propio del ResidueType (no operator_id)'
        );
    }
}

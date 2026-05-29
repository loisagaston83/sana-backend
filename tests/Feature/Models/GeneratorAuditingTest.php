<?php

namespace Tests\Feature\Models;

use App\Models\Generator;
use App\Models\Operator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auditoría del modelo Generator (T03 ciclo #2c — ADR-0015).
 *
 * Generator es HIJO del tenant: lleva el trait Auditable de owen-it y su
 * generateTags() devuelve el operator_id al que pertenece (NO su propio id,
 * como sí hace Operator que es la raíz). Ese tag alimenta idx_audits_tags y
 * habilita filtrar el audit trail del Generator por operador.
 *
 * Setup multi-tenant: se bindea un Operator REAL en el container y el trait
 * BelongsToOperator auto-setea operator_id (N3 — caso de producción: request
 * scopeado a un tenant). El conteo se afirma consultando `audits` DIRECTAMENTE
 * con DB::table (no vía ->audits()): en RED, sin el trait, la relación no
 * existiría y el test fallaría por "method audits() not found" enmascarando la
 * causa real (0 rows).
 *
 * Driver de tests = SQLite :memory: (phpunit.xml). audit.console activo en TestCase.
 */
class GeneratorAuditingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Crea un Operator real, lo bindea y devuelve un Generator creado bajo ese
     * operador (operator_id auto-seteado por BelongsToOperator, N3).
     */
    private function createGeneratorUnderOperator(): Generator
    {
        $operator = Operator::create([
            'business_name' => 'Operador auditoría',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ]);
        $this->app->instance(\App\Models\Operator::class, $operator);

        return Generator::create([
            'business_name' => 'Generador auditado',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
        ]);
    }

    #[Test]
    public function genera_un_audit_created_al_crear_un_generator(): void
    {
        $generator = $this->createGeneratorUnderOperator();

        // Confirma que el Generator SÍ persistió: el RED debe ser "0 audits",
        // no "no se pudo crear el Generator".
        $this->assertNotNull($generator->id, 'el Generator debe persistir antes de verificar la auditoría');

        $audits = DB::table('audits')
            ->where('auditable_type', Generator::class)
            ->where('auditable_id', $generator->id)
            ->get();

        $this->assertCount(
            1,
            $audits,
            'crear un Generator debe generar exactamente 1 audit (trait Auditable)'
        );

        $this->assertSame(
            'created',
            $audits->first()->event,
            "el audit debe registrar el evento 'created'"
        );
    }

    #[Test]
    public function el_audit_taggea_con_el_operator_id_del_generator(): void
    {
        $generator = $this->createGeneratorUnderOperator();

        $audit = DB::table('audits')
            ->where('auditable_type', Generator::class)
            ->where('auditable_id', $generator->id)
            ->first();

        $this->assertNotNull(
            $audit,
            'debe existir un audit para el Generator recién creado'
        );

        // Generator es hijo: el tag de scope es el operator_id, NO su propio id.
        $this->assertStringContainsString(
            (string) $generator->operator_id,
            (string) $audit->tags,
            'tags del audit debe contener el operator_id del Generator (scope multi-tenant)'
        );
    }
}

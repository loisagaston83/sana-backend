<?php

namespace Tests\Feature\Services\Auth;

use App\Models\User;
use App\Services\Auth\AuthAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * AuthAuditService (T04-B) — registra eventos de auth en la tabla `audits` con el
 * sentinel auditable_type='auth-event' (Audit::create directo, sin la maquinaria
 * de eventos de owen-it).
 *
 * audit.console está ON en TestCase: crear un User por factory deja un audit
 * 'created' (auditable_type='App\Models\User'). Para NO contar ese ruido, los
 * asserts filtran por el sentinel 'auth-event' — solo las filas del helper.
 *
 * Driver de tests = SQLite :memory:.
 */
class AuthAuditServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): AuthAuditService
    {
        return new AuthAuditService;
    }

    /** Última fila de auth-event (la del helper), aislada del ruido de consola. */
    private function lastAuthEvent(): ?Audit
    {
        return Audit::query()->where('auditable_type', 'auth-event')->latest('id')->first();
    }

    #[Test]
    public function record_con_user_crea_un_audit_auth_event(): void
    {
        $user = User::factory()->create();

        $this->service()->record('login', $user->id);

        // Exactamente 1 fila auth-event (el audit 'created' del User no cuenta:
        // su auditable_type es App\Models\User, no el sentinel).
        $this->assertSame(1, Audit::query()->where('auditable_type', 'auth-event')->count());

        $audit = $this->lastAuthEvent();
        $this->assertNotNull($audit);
        $this->assertSame('login', $audit->event);
        $this->assertSame('auth-event', $audit->auditable_type);
        $this->assertEquals($user->id, $audit->auditable_id);
        $this->assertEquals($user->id, $audit->user_id);
        $this->assertSame('auth', $audit->tags);
    }

    #[Test]
    public function record_sin_user_usa_auditable_id_cero_y_guarda_context(): void
    {
        // login_failed sin user: auditable_id=0, user_id null, context en new_values.
        $this->service()->record('login_failed', null, ['attempted_email' => 'nadie@sana.local']);

        $audit = $this->lastAuthEvent();
        $this->assertNotNull($audit);
        $this->assertSame('login_failed', $audit->event);
        $this->assertEquals(0, $audit->auditable_id, 'sin user → auditable_id = 0');
        $this->assertNull($audit->user_id, 'sin user → user_id null');
        // new_values casteado a json por el modelo de owen-it → array al leer.
        $this->assertSame(['attempted_email' => 'nadie@sana.local'], $audit->new_values);
    }

    #[Test]
    public function record_puebla_la_metadata_del_request(): void
    {
        $user = User::factory()->create();

        $this->service()->record('logout', $user->id);

        $audit = $this->lastAuthEvent();
        // Se escribe lo que trae el request actual (estable en el entorno de test).
        $this->assertSame(request()->url(), $audit->url);
        $this->assertSame(request()->ip(), $audit->ip_address);
        $this->assertSame(request()->userAgent(), $audit->user_agent);
    }

    #[Test]
    public function audits_no_tiene_operator_id(): void
    {
        // ADR-0015: el audit trail no se scopea por columna operator_id (va en tags).
        // El helper no puede setear lo que no existe.
        $this->assertFalse(
            Schema::hasColumn('audits', 'operator_id'),
            'audits NO debe tener columna operator_id (ADR-0015)'
        );
    }
}

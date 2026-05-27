<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

class ResolveOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        $uuid = $request->header('X-Operator-Id');

        if (! $uuid) {
            return response()->json(
                ['message' => 'Missing X-Operator-Id header', 'code' => 'operator_header_missing'],
                400
            );
        }

        $operator = DB::table('operators')->where('uuid', $uuid)->first();

        if (! $operator) {
            return response()->json(
                ['message' => 'Operator access denied', 'code' => 'operator_access_denied'],
                403
            );
        }

        $membership = DB::table('operator_user')
            ->where('operator_id', $operator->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            return response()->json(
                ['message' => 'Operator access denied', 'code' => 'operator_access_denied'],
                403
            );
        }

        app()->instance(\App\Models\Operator::class, $operator);
        app(PermissionRegistrar::class)->setPermissionsTeamId($operator->id);

        return $next($request);
    }
}

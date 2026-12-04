<?php

namespace App\Http\Middleware;

use App\Models\AdminAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Closure;
use Symfony\Component\HttpFoundation\Response;

class RecordAdminAuditLog
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $response = $next($request);

        if (
            ! $actor?->isAdmin() ||
            ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) ||
            $response->getStatusCode() < 200 ||
            $response->getStatusCode() >= 400
        ) {
            return $response;
        }

        $route = $request->route();
        $subject = collect($route?->parameters() ?? [])
            ->first(fn ($parameter) => $parameter instanceof Model);

        AdminAuditLog::query()->create([
            'actor_user_id' => $actor->id,
            'action' => $request->method(),
            'route_name' => $route?->getName(),
            'route_uri' => $route?->uri() ?? $request->path(),
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'response_status' => $response->getStatusCode(),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 512),
        ]);

        return $response;
    }
}

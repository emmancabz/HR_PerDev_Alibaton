<?php

namespace App\Http\Middleware;

use App\Support\ReadModelCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InvalidateReadModelCache
{
    private const DEPENDENCIES = [
        'performance' => ['succession'],
        'competency' => ['learning', 'training', 'succession'],
        'learning' => ['competency', 'training', 'succession'],
        'training' => ['competency', 'succession'],
        'users' => [
            'performance', 'competency', 'learning',
            'training', 'succession', 'recognition',
        ],
    ];

    public function handle(Request $request, Closure $next, string $domain): Response
    {
        $response = $next($request);

        $learningDraftAutosave = $domain === 'learning'
            && $request->isMethod('PUT')
            && (
                $request->routeIs('learning.api.versions.save')
                || preg_match('#^learning/api/versions/[^/]+$#', $request->path()) === 1
            );

        if (! $learningDraftAutosave
            && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && $response->getStatusCode() >= 200
            && $response->getStatusCode() < 400) {
            $responsePayload = method_exists($response, 'getData')
                ? $response->getData(true)
                : null;
            $returnedState = is_array($responsePayload)
                && isset($responsePayload['data'])
                && is_array($responsePayload['data'])
                && isset($responsePayload['data']['actor'])
                    ? $responsePayload['data']
                    : null;

            $domains = array_unique(array_merge(
                [$domain],
                ['dashboard', 'reports', 'users', 'notifications'],
                self::DEPENDENCIES[$domain] ?? [],
            ));

            foreach ($domains as $dependent) {
                ReadModelCache::bump($dependent);
            }

            if ($returnedState !== null && $request->user()) {
                ReadModelCache::put(
                    $domain,
                    $request->user(),
                    $returnedState
                );
            }
        }

        return $response;
    }
}

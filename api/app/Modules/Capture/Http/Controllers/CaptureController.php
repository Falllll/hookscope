<?php

declare(strict_types=1);

namespace App\Modules\Capture\Http\Controllers;

use App\Modules\Bins\Models\Bin;
use App\Modules\Capture\Actions\StoreCapturedRequest;
use App\Modules\Capture\Events\RequestCaptured;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public capture endpoint: any method at /h/{token}/{path?}.
 * Registered outside the web/api middleware groups, so no session, cookies or CSRF.
 */
final readonly class CaptureController
{
    /**
     * The capture URL shares the API's origin. A bin's custom body must never run as a
     * page there (it could read the XSRF cookie and call the API as a signed-in visitor),
     * so every capture response is sandboxed: no scripts, opaque origin, no MIME sniffing.
     */
    public const array SECURITY_HEADERS = [
        'Content-Security-Policy' => "sandbox; default-src 'none'",
        'X-Content-Type-Options' => 'nosniff',
    ];

    public function __construct(
        private StoreCapturedRequest $storeCapturedRequest,
        private Config $config,
    ) {}

    public function __invoke(Request $request, string $token, ?string $path = null): Response|JsonResponse
    {
        $bin = Bin::query()->where('token', $token)->first();

        if ($bin === null) {
            return $this->error(404, 'Unknown bin.');
        }

        if ($bin->isExpired()) {
            return $this->error(410, 'This bin has expired.');
        }

        $maxBytes = $this->config->integer('hookscope.max_body_bytes');
        $declaredLength = $request->headers->get('Content-Length');

        if (is_numeric($declaredLength) && (int) $declaredLength > $maxBytes) {
            return $this->error(413, "Body larger than {$maxBytes} bytes.");
        }

        // Raw bytes, never parsed input: signatures are computed over the exact body.
        $rawBody = $request->getContent();

        if (strlen($rawBody) > $maxBytes) {
            return $this->error(413, "Body larger than {$maxBytes} bytes.");
        }

        $captured = $this->storeCapturedRequest->handle($bin, $request, $path ?? '', $rawBody);

        // Queued broadcast (database queue): only a job row is written here, Reverb is never awaited.
        event(new RequestCaptured($captured));

        return new Response($bin->response_body, $bin->response_status, [
            ...$bin->response_headers,
            ...self::SECURITY_HEADERS,
        ]);
    }

    private function error(int $status, string $message): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status, self::SECURITY_HEADERS);
    }
}

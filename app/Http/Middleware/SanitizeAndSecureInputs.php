<?php

namespace App\Http\Middleware;

use App\Services\SecurityUploadService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global security middleware:
 * 1. Strips XSS / script payloads across form inputs (excluding password fields).
 * 2. Blocks executable (.exe, etc.) uploads and strips/disables embedded JavaScript inside uploaded PDFs.
 * 3. Attaches strict anti-XSS and security response headers.
 */
class SanitizeAndSecureInputs
{
    private const SKIP_INPUT_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'new_password_confirmation',
        '_token',
    ];

    public function __construct(
        private readonly SecurityUploadService $uploadSecurity = new SecurityUploadService(),
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // 1. Inspect every uploaded file globally (blocks .exe & strips PDF JS)
        foreach ($this->flattenFiles($request->allFiles()) as $field => $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $check = $this->uploadSecurity->inspectAndSanitize($file);
                if (!$check['safe']) {
                    $message = $check['error'] ?? 'Uploaded file was blocked for security reasons.';
                    if ($request->expectsJson() || $request->is('api/*')) {
                        return response()->json([
                            'success' => false,
                            'message' => $message,
                            'errors' => [$field => [$message]],
                        ], 422);
                    }

                    return redirect()->back()
                        ->withErrors([$field => $message])
                        ->with('error', $message)
                        ->withInput();
                }
            }
        }

        // 2. Sanitize string inputs against XSS / inline script injection
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            $sanitized = $this->sanitizeArray($request->all());
            $request->merge($sanitized);
        }

        /** @var Response $response */
        $response = $next($request);

        // 3. Attach security headers
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }

    private function sanitizeArray(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (in_array((string) $key, self::SKIP_INPUT_KEYS, true)) {
                $clean[$key] = $value;
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                $clean[$key] = $this->sanitizeString($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    public function sanitizeString(string $value): string
    {
        // Strip <script>...</script>, <iframe>, <object>, <embed>, inline event handlers, and javascript: URIs
        $cleaned = preg_replace('/<\s*script\b[^>]*>.*?<\s*\/\s*script\s*>/is', '', $value) ?? $value;
        $cleaned = preg_replace('/<\s*\/?\s*(script|iframe|object|embed|applet)\b[^>]*>/i', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\bon[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(javascript|vbscript)\s*:/i', '', $cleaned) ?? $cleaned;

        return $cleaned;
    }

    /**
     * @return array<string, UploadedFile>
     */
    private function flattenFiles(array $files, string $prefix = ''): array
    {
        $result = [];
        foreach ($files as $key => $value) {
            $fieldKey = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if ($value instanceof UploadedFile) {
                $result[$fieldKey] = $value;
            } elseif (is_array($value)) {
                $result = array_merge($result, $this->flattenFiles($value, $fieldKey));
            }
        }
        return $result;
    }
}

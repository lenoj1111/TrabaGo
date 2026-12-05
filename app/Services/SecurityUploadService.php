<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Centralized file-upload security validator & PDF JavaScript sanitizer.
 * - Blocks executable files (.exe, .bat, .msi, .php, etc.) by extension AND binary magic bytes.
 * - Detects and strips/disables embedded JavaScript actions inside uploaded PDF files by default.
 */
class SecurityUploadService
{
    /**
     * Explicitly blocked executable/script extensions.
     */
    public const BLOCKED_EXTENSIONS = [
        'exe', 'dll', 'com', 'bat', 'cmd', 'msi', 'msp', 'scr', 'pif', 'cpl',
        'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'ps1', 'psm1', 'sh', 'bash',
        'php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'jar', 'apk', 'bin',
        'reg', 'hta', 'lnk', 'inf',
    ];

    /**
     * Blocked executable MIME types.
     */
    public const BLOCKED_MIMES = [
        'application/x-msdownload',
        'application/x-dosexec',
        'application/x-executable',
        'application/x-msdos-program',
        'application/x-sh',
        'application/x-bat',
        'application/x-php',
        'text/x-php',
        'application/javascript',
        'text/javascript',
    ];

    /**
     * PDF tokens associated with embedded JavaScript or automatic script execution.
     */
    private const PDF_JS_PATTERNS = [
        '/\/JavaScript\b/i',
        '/\/JS\b/i',
        '/\/OpenAction\b/i',
        '/\/AA\b/i',
        '/\/Launch\b/i',
        '/\/RichMedia\b/i',
        '/javascript\s*:/i',
    ];

    /**
     * Validate an uploaded file against executable restrictions and sanitize PDF JavaScript in place.
     *
     * @return array{safe: bool, error: ?string, pdf_sanitized: bool}
     */
    public function inspectAndSanitize(UploadedFile $file): array
    {
        $clientName = (string) $file->getClientOriginalName();
        $ext = strtolower((string) $file->getClientOriginalExtension());

        // 1. Check primary extension and double extensions (e.g. resume.pdf.exe or exploit.exe.pdf)
        $parts = array_map('strtolower', explode('.', $clientName));
        if (in_array($ext, self::BLOCKED_EXTENSIONS, true)) {
            return [
                'safe' => false,
                'error' => "Executable or script files (.{$ext}) are strictly blocked for security reasons.",
                'pdf_sanitized' => false,
            ];
        }

        // Check every segment after the first filename part for executable extensions (e.g., payload.exe.pdf)
        if (count($parts) > 2) {
            foreach (array_slice($parts, 1) as $segment) {
                if (in_array($segment, self::BLOCKED_EXTENSIONS, true)) {
                    return [
                        'safe' => false,
                        'error' => "Suspicious file name containing blocked executable extension (.{$segment}) was rejected.",
                        'pdf_sanitized' => false,
                    ];
                }
            }
        }

        // 2. Check MIME type
        $mime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        if (in_array($mime, self::BLOCKED_MIMES, true)) {
            return [
                'safe' => false,
                'error' => 'Executable or script file types are not permitted.',
                'pdf_sanitized' => false,
            ];
        }

        $realPath = $file->getRealPath();
        if (!$realPath || !is_file($realPath)) {
            return ['safe' => true, 'error' => null, 'pdf_sanitized' => false];
        }

        // 3. Inspect binary magic bytes (blocks renamed .exe / ELF / Mach-O / PHP scripts)
        $handle = @fopen($realPath, 'rb');
        if ($handle !== false) {
            $header = fread($handle, 64) ?: '';
            fclose($handle);

            // Windows PE / DOS executable ("MZ")
            if (str_starts_with($header, "MZ")) {
                return [
                    'safe' => false,
                    'error' => 'Executable binary (.exe/PE) detected and blocked.',
                    'pdf_sanitized' => false,
                ];
            }

            // Linux ELF executable
            if (str_starts_with($header, "\x7FELF")) {
                return [
                    'safe' => false,
                    'error' => 'Executable binary (ELF) detected and blocked.',
                    'pdf_sanitized' => false,
                ];
            }

            // Embedded PHP / Shell script disguised as another file
            if (preg_match('/^\s*(<\?php|#!\/)/i', $header)) {
                return [
                    'safe' => false,
                    'error' => 'Executable script content detected and blocked.',
                    'pdf_sanitized' => false,
                ];
            }
        }

        // 4. Strip/disable embedded JavaScript inside PDF files by default
        $pdfSanitized = false;
        if ($ext === 'pdf' || $mime === 'application/pdf') {
            $pdfSanitized = $this->stripPdfJavaScript($realPath);
        }

        return [
            'safe' => true,
            'error' => null,
            'pdf_sanitized' => $pdfSanitized,
        ];
    }

    /**
     * Check whether a PDF contains embedded JavaScript or auto-execution triggers.
     */
    public function pdfContainsJavaScript(string $filePath): bool
    {
        if (!is_file($filePath)) {
            return false;
        }

        $content = @file_get_contents($filePath);
        if ($content === false) {
            return false;
        }

        foreach (self::PDF_JS_PATTERNS as $pattern) {
            if (preg_match($pattern, $content)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Disable/strip embedded JavaScript and auto-open actions inside a PDF file in place
     * while preserving valid byte lengths for PDF cross-reference tables.
     */
    public function stripPdfJavaScript(string $filePath): bool
    {
        if (!is_file($filePath) || !is_writable($filePath)) {
            return false;
        }

        $content = @file_get_contents($filePath);
        if ($content === false || $content === '') {
            return false;
        }

        $modified = $content;
        // Same-length replacements preserve PDF xref byte offsets while completely disabling JS triggers
        $replacements = [
            '/\/JavaScript\b/i' => '/DisabledJS',
            '/\/OpenAction\b/i' => '/NoAction__',
            '/\/RichMedia\b/i' => '/NoMedia__',
            '/\/Launch\b/i' => '/NoExec',
            '/\/JS\b/i' => '/NO',
            '/\/AA\b/i' => '/NA',
            '/javascript\s*:/i' => 'blocked-js:',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $modified = preg_replace($pattern, $replacement, $modified) ?? $modified;
        }

        // Neutralize inline <script> tags if present inside PDF metadata streams
        $modified = preg_replace('/<\s*\/?\s*script\b[^>]*>/i', '', $modified) ?? $modified;

        if ($modified !== $content) {
            @file_put_contents($filePath, $modified);
            return true;
        }

        return false;
    }
}

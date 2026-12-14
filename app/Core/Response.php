<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Standardized JSON and CSV HTTP Response Formatter.
 */
final class Response
{
    public static function json(array $payload, int $statusCode = 200, array $headers = []): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');

        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function success(mixed $data = null, string $message = 'OK', int $statusCode = 200, array $meta = []): never
    {
        $body = [
            'success' => true,
            'message' => $message,
            'data'    => $data,
        ];
        if (!empty($meta)) {
            $body['meta'] = $meta;
        }
        self::json($body, $statusCode);
    }

    public static function error(string $message, int $statusCode = 400, array $errors = []): never
    {
        $body = [
            'success' => false,
            'message' => $message,
        ];
        if (!empty($errors)) {
            $body['errors'] = $errors;
        }
        self::json($body, $statusCode);
    }

    public static function csv(string $filename, array $headers, array $rows): never
    {
        http_response_code(200);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) . '"');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }
        exit;
    }
}

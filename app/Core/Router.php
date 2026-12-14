<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\User;
use Throwable;

/**
 * Centralized REST API Router.
 * Handles route registration, HTTP method validation, JSON body parsing,
 * dual authentication (PHP Session + Mobile Bearer Token), CSRF validation,
 * and structured JSON error responses.
 */
final class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, params:array, handler:callable, auth:bool}> */
    private array $routes = [];
    private array $securityConfig;

    public function __construct(array $securityConfig = [])
    {
        $this->securityConfig = $securityConfig;
    }

    public function add(string $method, string $pattern, callable $handler, bool $requireAuth = true, ?string $requireRole = null): void
    {
        $paramNames = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m) use (&$paramNames): string {
            $paramNames[] = $m[1];
            return '(?P<' . $m[1] . '>[^/]+)';
        }, $pattern);

        $this->routes[] = [
            'method'  => strtoupper($method),
            'pattern' => $pattern,
            'regex'   => '#^' . $regex . '$#',
            'params'  => $paramNames,
            'handler' => $handler,
            'auth'    => $requireAuth,
            'role'    => $requireRole,
        ];
    }

    public function get(string $pattern, callable $handler, bool $auth = true, ?string $role = null): void    { $this->add('GET', $pattern, $handler, $auth, $role); }
    public function post(string $pattern, callable $handler, bool $auth = true, ?string $role = null): void   { $this->add('POST', $pattern, $handler, $auth, $role); }
    public function put(string $pattern, callable $handler, bool $auth = true, ?string $role = null): void    { $this->add('PUT', $pattern, $handler, $auth, $role); }
    public function delete(string $pattern, callable $handler, bool $auth = true, ?string $role = null): void { $this->add('DELETE', $pattern, $handler, $auth, $role); }

    public function dispatch(string $method, string $uriPath): void
    {
        $method = strtoupper($method);
        $path = '/' . trim($uriPath, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        // Handle CORS preflight cleanly for local dev / mobile
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        $matchedPathDifferentMethod = false;
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches)) {
                if ($route['method'] !== $method) {
                    $matchedPathDifferentMethod = true;
                    $allowedMethods[] = $route['method'];
                    continue;
                }

                $params = [];
                foreach ($route['params'] as $name) {
                    $params[$name] = $matches[$name] ?? null;
                }

                try {
                    $request = $this->buildRequest($method, $params);
                    if ($route['auth']) {
                        $authContext = $this->authenticate($method, $path);
                        $request['user'] = $authContext['user'];
                        $request['auth_mode'] = $authContext['mode'];
                        $request['platform'] = $authContext['platform'];

                        if (!empty($route['role']) && ($request['user']['role'] ?? 'user') !== $route['role']) {
                            SystemLogger::log(
                                'forbidden_api_access',
                                'security',
                                "Unauthorized role attempted to access {$method} {$path}",
                                'warning',
                                (int)$request['user']['id'],
                                (string)($request['user']['role'] ?? 'user'),
                                'endpoint',
                                null,
                                ['required_role' => $route['role'], 'path' => $path]
                            );
                            Response::error('Forbidden: administrator privileges required.', 403);
                        }
                    } else {
                        $request['user'] = Session::user();
                        $request['auth_mode'] = $request['user'] ? 'session' : 'guest';
                        $request['platform'] = $this->detectPlatform();
                    }

                    call_user_func($route['handler'], $request);
                    return;
                } catch (\InvalidArgumentException $e) {
                    Response::error($e->getMessage(), 422);
                } catch (\PDOException $e) {
                    error_log('[MediKin DB Query Error] ' . $e->getMessage());
                    Response::error('Database error. Please verify that database/schema.sql has been imported into medikin_db.', 500);
                } catch (\RuntimeException $e) {
                    $code = $e->getCode();
                    $httpCode = (is_int($code) && $code >= 400 && $code <= 599) ? $code : 400;
                    Response::error($e->getMessage(), $httpCode);
                } catch (Throwable $e) {
                    error_log('[MediKin API Exception] ' . $e->getMessage());
                    Response::error('An internal server error occurred. Please try again later.', 500);
                }
            }
        }

        if ($matchedPathDifferentMethod) {
            Response::json(
                ['success' => false, 'message' => 'HTTP method not allowed for this endpoint.'],
                405,
                ['Allow' => implode(', ', array_unique($allowedMethods))]
            );
        }

        Response::error('API endpoint not found.', 404);
    }

    private function buildRequest(string $method, array $params): array
    {
        $rawBody = file_get_contents('php://input');
        $body = [];
        if ($rawBody !== false && trim($rawBody) !== '') {
            $decoded = json_decode($rawBody, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $body = $decoded;
            } elseif (!empty($_POST)) {
                $body = $_POST;
            } else {
                Response::error('Invalid JSON request payload.', 400);
            }
        } elseif (!empty($_POST)) {
            $body = $_POST;
        }

        return [
            'method'  => $method,
            'params'  => $params,
            'query'   => $_GET,
            'body'    => $body,
            'headers' => $this->getHeaders(),
        ];
    }

    private function authenticate(string $method, string $path = ''): array
    {
        // 1. Check Bearer Token (Native Android / API clients)
        $headers = $this->getHeaders();
        $authHeader = $headers['authorization'] ?? '';
        if (str_starts_with($authHeader, 'Bearer ')) {
            $plainToken = trim(substr($authHeader, 7));
            if ($plainToken === '') {
                SystemLogger::log('unauthorized_api_access', 'security', "Missing bearer token on {$method} {$path}", 'warning', null, 'guest');
                Response::error('Missing bearer token.', 401);
            }
            $userModel = new User();
            $user = $userModel->findByApiToken($plainToken);
            if (!$user) {
                SystemLogger::log('invalid_api_token', 'security', "Invalid or expired bearer token on {$method} {$path}", 'warning', null, 'guest');
                Response::error('Invalid or expired API token.', 401);
            }
            return [
                'user'     => $user,
                'mode'     => 'token',
                'platform' => $this->detectPlatform('android'),
            ];
        }

        // 2. Check PHP Session (Web Application)
        Session::start($this->securityConfig);
        if (!Session::isAuthenticated()) {
            SystemLogger::log('unauthorized_api_access', 'security', "Unauthenticated request to {$method} {$path}", 'warning', null, 'guest');
            Response::error('Authentication required. Please sign in.', 401);
        }

        // 3. Enforce CSRF protection on state-changing session requests
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $csrfHeader = $headers['x-csrf-token'] ?? ($headers['x-xsrf-token'] ?? null);
            if (!Session::verifyCsrf($csrfHeader)) {
                $u = Session::user();
                SystemLogger::log('csrf_validation_failed', 'security', "CSRF validation failed on {$method} {$path}", 'warning', $u ? (int)$u['id'] : null, $u ? (string)$u['role'] : 'user');
                Response::error('Invalid or missing CSRF token.', 403);
            }
        }

        return [
            'user'     => Session::user(),
            'mode'     => 'session',
            'platform' => $this->detectPlatform('web'),
        ];
    }

    private function detectPlatform(string $default = 'web'): string
    {
        $headers = $this->getHeaders();
        $p = strtolower(trim((string)($headers['x-medikin-platform'] ?? '')));
        return in_array($p, ['web', 'android'], true) ? $p : $default;
    }

    private function getHeaders(): array
    {
        $out = [];
        foreach ($_SERVER as $key => $val) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $out[$name] = (string)$val;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $out['content-type'] = (string)$_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && !isset($out['authorization'])) {
            $out['authorization'] = (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        return $out;
    }
}

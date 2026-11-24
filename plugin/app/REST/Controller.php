<?php

declare(strict_types=1);

namespace Versolect\REST;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Shared base for every REST controller.
 *
 * Permissions are capabilities only. WordPress core already checks the nonce
 * of cookie-authenticated requests and treats the user as logged out without
 * one, so a nonce proves nothing about what a user may do.
 */
abstract class Controller
{
    public const NAMESPACE = 'versolect/v1';

    public function __construct(protected WordPressContextInterface $wp)
    {
    }

    /**
     * Register the controller's routes. Called on rest_api_init.
     */
    abstract public function register(): void;

    /**
     * Permission callback: administer languages and settings.
     */
    public function canManage(): bool|WP_Error
    {
        return $this->wp->currentUserCan('manage_options') ?: $this->forbidden();
    }

    /**
     * Permission callback: read data every editor screen needs.
     */
    public function canEdit(): bool|WP_Error
    {
        return $this->wp->currentUserCan('edit_posts') ?: $this->forbidden();
    }

    protected function canEditObject(string $objectType, int $objectId): bool
    {
        return $objectId > 0 && match ($objectType) {
            'post' => $this->wp->currentUserCan('edit_post', $objectId),
            'term' => $this->wp->currentUserCan('edit_term', $objectId),
            default => false,
        };
    }

    protected function forbidden(): WP_Error
    {
        return new WP_Error(
            'versolect_forbidden',
            __('You are not allowed to perform this action.', 'versolect'),
            ['status' => rest_authorization_required_code()]
        );
    }

    /**
     * @param array<string, array<string, mixed>> $args
     */
    protected function route(
        string $path,
        string $methods,
        callable $callback,
        callable $permission,
        array $args = []
    ): void {
        register_rest_route(self::NAMESPACE, $path, [
            'methods' => $methods,
            'callback' => $callback,
            'permission_callback' => $permission,
            'args' => $args,
        ]);
    }

    /**
     * The parameters declared for the route that the client actually sent.
     *
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    protected function input(WP_REST_Request $request, array $keys): array
    {
        $input = [];

        foreach ($keys as $key) {
            if ($request->has_param($key)) {
                $input[$key] = $request->get_param($key);
            }
        }

        return $input;
    }

    /**
     * Run a domain operation and answer rule violations with 422.
     *
     * @param callable(): mixed $operation
     */
    protected function respond(callable $operation, int $status = 200): WP_REST_Response|WP_Error
    {
        try {
            return new WP_REST_Response(['data' => $operation()], $status);
        } catch (DomainException $e) {
            return new WP_Error('versolect_invalid', $e->getMessage(), ['status' => 422]);
        }
    }

    protected function notFound(): WP_Error
    {
        return new WP_Error('versolect_not_found', __('Not found.', 'versolect'), ['status' => 404]);
    }
}

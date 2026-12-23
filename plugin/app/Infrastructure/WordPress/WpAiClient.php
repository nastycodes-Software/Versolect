<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

use Versolect\Domains\MachineTranslation\Contracts\LanguageModelInterface;
use Versolect\Domains\MachineTranslation\Exceptions\ModelException;
use Versolect\Domains\Settings\Services\SettingsManager;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;

/**
 * The AI client of WordPress 7.0 and later. Providers and their keys belong to
 * WordPress (Settings > Connectors); this plugin never sees them.
 */
final class WpAiClient implements LanguageModelInterface
{
    /** Seconds. Long texts need more than the 30 of WordPress. */
    private const TIMEOUT = 90.0;

    public function __construct(private SettingsManager $settings)
    {
    }

    public function state(): string
    {
        return match (true) {
            !function_exists('wp_ai_client_prompt') || !function_exists('wp_supports_ai') => self::UNSUPPORTED,
            !wp_supports_ai() => self::DISABLED,
            !$this->prompt('Hello', 'Translate.')->is_supported_for_text_generation() => self::UNCONNECTED,
            default => self::READY,
        };
    }

    public function providers(): array
    {
        if (in_array($this->state(), [self::UNSUPPORTED, self::DISABLED], true)) {
            return [];
        }

        $registry = AiClient::defaultRegistry();
        $connectors = function_exists('wp_get_connectors') ? wp_get_connectors() : [];

        return array_map(static fn (string $id): array => [
            'id' => $id,
            'name' => (string) ($connectors[$id]['name'] ?? $id),
            'isConnected' => $registry->isProviderConfigured($id),
        ], array_map('strval', $registry->getRegisteredProviderIds()));
    }

    public function answer(string $instructions, string $prompt, array $schema): string
    {
        if (!function_exists('wp_ai_client_prompt')) {
            throw new ModelException(esc_html__('Translation with AI needs WordPress 7.0 or later.', 'versolect'), false);
        }

        $builder = $this->prompt($prompt, $instructions)->as_json_response($schema);

        // Not every model can promise JSON. The instructions ask for it, too.
        if (!$builder->is_supported_for_text_generation()) {
            $builder = $this->prompt($prompt, $instructions);
        }

        $answer = $builder->generate_text();

        if (!is_wp_error($answer)) {
            return $answer;
        }

        $code = (string) $answer->get_error_code();
        $status = (int) ($answer->get_error_data()['status'] ?? 500);

        if ($code === 'prompt_token_limit_reached') {
            return '';
        }

        // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for JSON.
        throw new ModelException(
            $answer->get_error_message(),
            $code !== 'prompt_prevented' && ($status >= 500 || in_array($status, [408, 409, 425, 429], true))
        );
        // phpcs:enable
    }

    private function prompt(string $text, string $instructions): \WP_AI_Client_Prompt_Builder
    {
        $builder = wp_ai_client_prompt($text)
            ->using_system_instruction($instructions)
            ->using_request_options(RequestOptions::fromArray([RequestOptions::KEY_TIMEOUT => self::TIMEOUT]));
        $provider = $this->settings->get()->aiProvider;

        // One that was disconnected since then must not stop the others.
        if ($provider !== '' && AiClient::defaultRegistry()->hasProvider($provider)) {
            $builder = $builder->using_provider($provider);
        }

        // For example to prefer a model.
        $filtered = apply_filters('versolect_ai_prompt', $builder);

        return $filtered instanceof \WP_AI_Client_Prompt_Builder ? $filtered : $builder;
    }
}

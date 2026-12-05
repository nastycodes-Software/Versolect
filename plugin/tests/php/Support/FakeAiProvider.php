<?php

declare(strict_types=1);

namespace Versolect\Tests\Support;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\AbstractProvider;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Providers\ProviderRegistry;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;

/**
 * A provider as a plugin would add it to WordPress, but without a network. The
 * requests go through the real AI client of WordPress.
 */
final class FakeAiProvider extends AbstractProvider
{
    public static bool $isConnected = false;
    /** Whether the model can promise JSON. */
    public static bool $hasSchema = true;
    /** @var callable(array<string, mixed>, string): string|null Gets the message and the instructions. */
    public static $answer = null;
    /** @var list<array{message: array<string, mixed>, instructions: string, hasSchema: bool}> */
    public static array $requests = [];

    /**
     * Hides the providers that are connected on the site. Otherwise tests would
     * send texts to them, which can cost money.
     */
    public static function isolate(): void
    {
        self::$isConnected = false;

        if (class_exists(AiClient::class)) {
            $registry = new ProviderRegistry();
            $registry->registerProvider(self::class);
            (new \ReflectionProperty(AiClient::class, 'defaultRegistry'))->setValue(null, $registry);
        }
    }

    public static function connect(callable $answer): void
    {
        self::$isConnected = true;
        self::$hasSchema = true;
        self::$answer = $answer;
        self::$requests = [];
    }

    /**
     * Answers every text with what the callback makes of it. Null leaves it out.
     */
    public static function translate(callable $translate): void
    {
        self::connect(static fn (array $message): string => (string) json_encode(['translations' => array_values(array_filter(
            array_map(static function (array $text) use ($translate): ?array {
                $answer = $translate($text['text']);

                return $answer === null ? null : ['id' => $text['id'], 'text' => $answer];
            }, $message['texts'])
        ))]));
    }

    protected static function createProviderMetadata(): ProviderMetadata
    {
        return new ProviderMetadata('fake', 'Fake', ProviderTypeEnum::server());
    }

    protected static function createProviderAvailability(): ProviderAvailabilityInterface
    {
        return new class implements ProviderAvailabilityInterface {
            public function isConfigured(): bool
            {
                return FakeAiProvider::$isConnected;
            }
        };
    }

    protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface
    {
        return new class implements ModelMetadataDirectoryInterface {
            public function listModelMetadata(): array
            {
                return FakeAiProvider::$isConnected ? [$this->getModelMetadata('fake-1')] : [];
            }

            public function hasModelMetadata(string $modelId): bool
            {
                return $modelId === 'fake-1';
            }

            public function getModelMetadata(string $modelId): ModelMetadata
            {
                $options = [
                    new SupportedOption(OptionEnum::systemInstruction()),
                    new SupportedOption(OptionEnum::inputModalities(), [[ModalityEnum::text()]]),
                    new SupportedOption(OptionEnum::outputModalities(), [[ModalityEnum::text()]]),
                ];

                if (FakeAiProvider::$hasSchema) {
                    $options[] = new SupportedOption(OptionEnum::outputMimeType(), ['text/plain', 'application/json']);
                    $options[] = new SupportedOption(OptionEnum::outputSchema());
                }

                return new ModelMetadata($modelId, 'Fake 1', [CapabilityEnum::textGeneration()], $options);
            }
        };
    }

    protected static function createModel(ModelMetadata $modelMetadata, ProviderMetadata $providerMetadata): ModelInterface
    {
        return new class ($modelMetadata, $providerMetadata) implements ModelInterface, TextGenerationModelInterface {
            private ModelConfig $config;

            public function __construct(private ModelMetadata $model, private ProviderMetadata $provider)
            {
                $this->config = new ModelConfig();
            }

            public function metadata(): ModelMetadata
            {
                return $this->model;
            }

            public function providerMetadata(): ProviderMetadata
            {
                return $this->provider;
            }

            public function setConfig(ModelConfig $config): void
            {
                $this->config = $config;
            }

            public function getConfig(): ModelConfig
            {
                return $this->config;
            }

            public function generateTextResult(array $prompt): GenerativeAiResult
            {
                $message = (array) json_decode((string) $prompt[0]->getParts()[0]->getText(), true);
                $instructions = (string) $this->config->getSystemInstruction();
                FakeAiProvider::$requests[] = [
                    'message' => $message,
                    'instructions' => $instructions,
                    'hasSchema' => $this->config->getOutputSchema() !== null,
                ];

                return new GenerativeAiResult(
                    'fake',
                    [new Candidate(
                        new ModelMessage([new MessagePart((FakeAiProvider::$answer)($message, $instructions))]),
                        FinishReasonEnum::stop()
                    )],
                    new TokenUsage(1, 1, 2),
                    $this->provider,
                    $this->model
                );
            }
        };
    }
}

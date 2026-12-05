<?php

declare(strict_types=1);

namespace Versolect\Domains\MachineTranslation\Contracts;

use Versolect\Domains\MachineTranslation\Exceptions\ModelException;

/**
 * A language model that somebody has connected to the site.
 */
interface LanguageModelInterface
{
    /** This version of WordPress has no connection to language models. */
    public const UNSUPPORTED = 'unsupported';
    /** The site or its host has turned them off. */
    public const DISABLED = 'disabled';
    /** There is no provider that can write text. */
    public const UNCONNECTED = 'unconnected';
    public const READY = 'ready';

    /**
     * May ask the providers, so do not call it on every page.
     *
     * @return self::*
     */
    public function state(): string;

    /**
     * @return list<array{id: string, name: string, isConnected: bool}>
     */
    public function providers(): array;

    /**
     * @param array<string, mixed> $schema JSON schema of the answer. A model may ignore it.
     * @return string Empty if the answer would have been too long.
     * @throws ModelException
     */
    public function answer(string $instructions, string $prompt, array $schema): string;
}

<?php

declare(strict_types=1);

namespace Versolect\Domains\Language;

/**
 * Suggestions for new languages: a code, names, a flag and the text direction
 * for a locale.
 */
final class Catalog
{
    /** The usual locale of common languages: code, English name, own name, flag. */
    private const COMMON = [
        'en_US' => ['en', 'English', 'English', '🇺🇸'],
        'de_DE' => ['de', 'German', 'Deutsch', '🇩🇪'],
        'fr_FR' => ['fr', 'French', 'Français', '🇫🇷'],
        'es_ES' => ['es', 'Spanish', 'Español', '🇪🇸'],
        'it_IT' => ['it', 'Italian', 'Italiano', '🇮🇹'],
        'pt_PT' => ['pt', 'Portuguese', 'Português', '🇵🇹'],
        'nl_NL' => ['nl', 'Dutch', 'Nederlands', '🇳🇱'],
        'ru_RU' => ['ru', 'Russian', 'Русский', '🇷🇺'],
        'ja' => ['ja', 'Japanese', '日本語', '🇯🇵'],
        'zh_CN' => ['zh', 'Chinese', '中文', '🇨🇳'],
        'ko_KR' => ['ko', 'Korean', '한국어', '🇰🇷'],
        'ar' => ['ar', 'Arabic', 'العربية', '🇸🇦'],
        'hi_IN' => ['hi', 'Hindi', 'हिन्दी', '🇮🇳'],
        'tr_TR' => ['tr', 'Turkish', 'Türkçe', '🇹🇷'],
        'pl_PL' => ['pl', 'Polish', 'Polski', '🇵🇱'],
        'sv_SE' => ['sv', 'Swedish', 'Svenska', '🇸🇪'],
        'da_DK' => ['da', 'Danish', 'Dansk', '🇩🇰'],
        'fi_FI' => ['fi', 'Finnish', 'Suomi', '🇫🇮'],
        'nb_NO' => ['nb', 'Norwegian Bokmål', 'Norsk bokmål', '🇳🇴'],
        'uk' => ['uk', 'Ukrainian', 'Українська', '🇺🇦'],
        'cs_CZ' => ['cs', 'Czech', 'Čeština', '🇨🇿'],
        'el' => ['el', 'Greek', 'Ελληνικά', '🇬🇷'],
        'he_IL' => ['he', 'Hebrew', 'עברית', '🇮🇱'],
        'th' => ['th', 'Thai', 'ไทย', '🇹🇭'],
        'vi' => ['vi', 'Vietnamese', 'Tiếng Việt', '🇻🇳'],
        'id_ID' => ['id', 'Indonesian', 'Bahasa Indonesia', '🇮🇩'],
        'ms_MY' => ['ms', 'Malay', 'Bahasa Melayu', '🇲🇾'],
        'ro_RO' => ['ro', 'Romanian', 'Română', '🇷🇴'],
        'hu_HU' => ['hu', 'Hungarian', 'Magyar', '🇭🇺'],
        'bg_BG' => ['bg', 'Bulgarian', 'Български', '🇧🇬'],
        'hr_HR' => ['hr', 'Croatian', 'Hrvatski', '🇭🇷'],
        'sk_SK' => ['sk', 'Slovak', 'Slovenčina', '🇸🇰'],
        'sl_SI' => ['sl', 'Slovenian', 'Slovenščina', '🇸🇮'],
        'lt_LT' => ['lt', 'Lithuanian', 'Lietuvių', '🇱🇹'],
        'lv_LV' => ['lv', 'Latvian', 'Latviešu', '🇱🇻'],
        'et' => ['et', 'Estonian', 'Eesti', '🇪🇪'],
    ];

    private const RTL = ['ar', 'ary', 'arq', 'azb', 'ckb', 'dv', 'fa', 'haz', 'he', 'ps', 'sd', 'skr', 'ug', 'ur'];

    /**
     * @param array<string, array{language: string, english_name: string, native_name: string, iso: array<int, string>}> $known
     *        Languages WordPress is translated into, in the format of its API.
     * @return list<array{code: string, locale: string, englishName: string, nativeName: string, flag: string, isRtl: bool}>
     */
    public static function all(array $known): array
    {
        $entries = [];

        foreach (self::COMMON as $locale => [$code, $english, $native, $flag]) {
            $entries[$locale] = self::entry($code, $locale, $english, $native, $flag);
        }

        $taken = array_column($entries, 'code');

        foreach ($known as $locale => $language) {
            if (isset($entries[$locale]) || preg_match('/^[a-z]{2,3}(_[A-Za-z0-9]{2,12})*$/D', $locale) !== 1) {
                continue;
            }

            $code = (string) (reset($language['iso']) ?: strtok($locale, '_'));

            if (in_array($code, $taken, true)) {
                // Another variant of a common language, for example "de-at".
                $code = strtolower(str_replace('_', '-', $locale));
            }

            $taken[] = $code;
            $entries[$locale] = self::entry(
                $code,
                $locale,
                $language['english_name'],
                $language['native_name'],
                self::flag($locale)
            );
        }

        uasort($entries, static fn (array $a, array $b): int => strcasecmp($a['englishName'], $b['englishName']));

        return array_values($entries);
    }

    /**
     * @return array{code: string, locale: string, englishName: string, nativeName: string, flag: string, isRtl: bool}
     */
    private static function entry(string $code, string $locale, string $english, string $native, string $flag): array
    {
        return [
            'code' => $code,
            'locale' => $locale,
            'englishName' => $english,
            'nativeName' => $native,
            'flag' => $flag,
            'isRtl' => in_array(strtok($locale, '_'), self::RTL, true),
        ];
    }

    /**
     * Emoji for the country of a locale, or an empty string.
     */
    private static function flag(string $locale): string
    {
        if (preg_match('/_([A-Z])([A-Z])(_|$)/', $locale, $letters) !== 1) {
            return '';
        }

        // Two letters of their own alphabet: "regional indicators", from A = U+1F1E6.
        return html_entity_decode(sprintf('&#%d;&#%d;', 0x1F1E6 + ord($letters[1]) - 65, 0x1F1E6 + ord($letters[2]) - 65));
    }
}

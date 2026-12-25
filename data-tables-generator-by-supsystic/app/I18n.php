<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Data Tables: the plugin's languages.
 *
 * Settings › Language › "Plugin language" (supsystic_tbl_settings['plugin_language']): '' = Default (auto) — the admin
 * in the WordPress user's language, the site in the site's language (determine_locale()), English when there is no
 * file for it; or one language for the whole plugin everywhere (admin, tables on the site, emails). Only the plugin's
 * own text domain (data-tables-generator-by-supsystic, shared by Data Tables PRO) follows it: the language of WordPress
 * never changes.
 *
 * The text domain is the WordPress.org slug since 1.18.3 (before: supsystic_tables). The files, in the order WordPress
 * looks a string up (the first file that has it wins):
 * 1. the site's own translations: Loco Translate's custom files (wp-content/languages/loco/plugins/, new and old name)
 *    and wp-content/languages/plugins/supsystic_tables-<locale>.mo (WordPress.org never made files with that name);
 * 2. the plugin's own files in app/langs/ (complete for the shipped languages), then Data Tables PRO's in its
 *    languages/ folder (filter supsystic_tables_translation_dirs);
 * 3. the WordPress.org language pack (wp-content/languages/plugins/data-tables-generator-by-supsystic-<locale>.mo),
 *    only for the strings the files above do not have: a partial or older pack never replaces them.
 * A locale without its own file takes the file of its language (fr_CA → fr_FR, de_CH / de_DE_formal → de_DE,
 * pt_PT → pt_BR, es_MX → es_ES). The list of languages is the files in app/langs/.
 * The old domain gets the same translations, so __('…', 'supsystic_tables') in an older Data Tables PRO, a theme or a
 * snippet keeps working.
 */
final class SupsysticTablesI18n
{
  const DOMAIN = 'data-tables-generator-by-supsystic';
  /** The text domain up to 1.18.2 */
  const OLD_DOMAIN = 'supsystic_tables';
  /** The plugin's settings (Settings page), key plugin_language */
  const SETTINGS = 'supsystic_tbl_settings';
  const KEY = 'plugin_language';

  /** Native names of the languages the plugin may have (anything else: PHP intl, else the locale code) */
  const NAMES = [
    'en_US' => 'English', 'fr_FR' => 'Français', 'de_DE' => 'Deutsch', 'es_ES' => 'Español', 'pt_BR' => 'Português (Brasil)',
    'pt_PT' => 'Português (Portugal)', 'it_IT' => 'Italiano', 'nl_NL' => 'Nederlands', 'pl_PL' => 'Polski',
    'ru_RU' => 'Русский', 'uk' => 'Українська', 'ja' => '日本語',
    'ko_KR' => '한국어', 'tr_TR' => 'Türkçe', 'sv_SE' => 'Svenska', 'da_DK' => 'Dansk', 'nb_NO' => 'Norsk bokmål',
    'fi' => 'Suomi', 'cs_CZ' => 'Čeština', 'sk_SK' => 'Slovenčina', 'hu_HU' => 'Magyar', 'ro_RO' => 'Română',
    'el' => 'Ελληνικά', 'he_IL' => 'עברית', 'ar' => 'العربية', 'id_ID' => 'Bahasa Indonesia', 'vi' => 'Tiếng Việt',
    'th' => 'ไทย', 'bg_BG' => 'Български', 'hr' => 'Hrvatski', 'sr_RS' => 'Српски', 'sl_SI' => 'Slovenščina',
    'lt_LT' => 'Lietuvių', 'lv' => 'Latviešu', 'et' => 'Eesti', 'ca' => 'Català', 'fa_IR' => 'فارسی', 'hi_IN' => 'हिन्दी',
  ];

  /** The folders whose files go into the text domain, in order: dir => file prefix (PRO adds its own) */
  public static function dirs(): array
  {
    $dirs = [dirname(__FILE__) . '/langs/' => self::DOMAIN];
    return (array) apply_filters('supsystic_tables_translation_dirs', $dirs);
  }

  /** The locales that have a translation file in a folder (data-tables-generator-by-supsystic-fr_FR.mo / .l10n.php) */
  public static function localesIn(string $dir, string $prefix): array
  {
    static $cache = [];
    $key = $dir . '|' . $prefix;
    if (isset($cache[$key])) {
      return $cache[$key];
    }
    $out = [];
    $files = is_dir($dir) ? (array) @scandir($dir) : [];
    foreach ($files as $file) {
      if (preg_match('/^' . preg_quote($prefix, '/') . '-([a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?)\.(?:mo|l10n\.php)$/', (string) $file, $m)) {
        $out[$m[1]] = true;
      }
    }
    return $cache[$key] = array_keys($out);
  }

  /** The file to use for a locale: its own, else its language's main one (fr_CA → fr_FR), else any of its language */
  public static function bestLocale(string $locale, array $have): string
  {
    if ($locale === '' || !$have) {
      return '';
    }
    if (in_array($locale, $have, true)) {
      return $locale;
    }
    $lang = strtolower((string) strtok($locale, '_'));
    $preferred = ['pt' => 'pt_BR', 'es' => 'es_ES', 'en' => 'en_US'];
    foreach ([$preferred[$lang] ?? '', $lang . '_' . strtoupper($lang), $lang] as $try) {
      if ($try !== '' && in_array($try, $have, true)) {
        return $try;
      }
    }
    $same = array_values(array_filter($have, static function ($l) use ($lang) {
      return strtolower((string) strtok($l, '_')) === $lang;
    }));
    sort($same);
    return $same[0] ?? '';
  }

  /** Settings › Plugin language: English and every language the plugin has a file for, names in their own language */
  public static function languages(): array
  {
    $list = [];
    foreach (self::localesIn(dirname(__FILE__) . '/langs/', self::DOMAIN) as $locale) {
      $list[$locale] = self::name($locale);
    }
    asort($list, SORT_NATURAL | SORT_FLAG_CASE);
    return ['en_US' => self::name('en_US')] + $list;
  }

  public static function name(string $locale): string
  {
    if (isset(self::NAMES[$locale])) {
      return self::NAMES[$locale];
    }
    $lang = (string) strtok($locale, '_');
    if (class_exists('Locale')) {
      $name = (string) \Locale::getDisplayName($locale, $locale);
      if ($name !== '' && $name !== $locale) {
        return function_exists('mb_convert_case') ? mb_convert_case(mb_substr($name, 0, 1), MB_CASE_UPPER) . mb_substr($name, 1) : ucfirst($name);
      }
    }
    foreach (self::NAMES as $code => $name) {
      if ((string) strtok($code, '_') === $lang) {
        return $name . ' (' . $locale . ')';
      }
    }
    return $locale;
  }

  /** A valid locale code or '' */
  public static function clean($value): string
  {
    $value = is_string($value) ? trim($value) : '';
    return preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?$/', $value) ? $value : '';
  }

  /** The chosen language, '' = Default (auto) */
  public static function setting(): string
  {
    $settings = get_option(self::SETTINGS);
    return is_array($settings) && isset($settings[self::KEY]) ? self::clean($settings[self::KEY]) : '';
  }

  /** The language the plugin speaks now: the one chosen in Settings, else the user's (admin) or the site's (front) */
  public static function locale(): string
  {
    $chosen = self::setting();
    return $chosen !== '' ? $chosen : (string) determine_locale();
  }

  /** A translation file exists (.mo, or the .l10n.php WordPress 6.5+ prefers) */
  private static function exists(string $mo): bool
  {
    return is_readable($mo) || is_readable(substr($mo, 0, -3) . '.l10n.php');
  }

  /** The files to load for a locale, in order (none for English) */
  public static function files(string $locale): array
  {
    if ($locale === '' || strtolower((string) strtok($locale, '_')) === 'en') {
      return [];
    }
    $files = [];
    // 1. the site's own translations (Loco Translate's custom folder, and any file under the old domain's name)
    foreach ([
      WP_LANG_DIR . '/loco/plugins/' . self::DOMAIN . '-' . $locale . '.mo',
      WP_LANG_DIR . '/loco/plugins/' . self::OLD_DOMAIN . '-' . $locale . '.mo',
      WP_LANG_DIR . '/plugins/' . self::OLD_DOMAIN . '-' . $locale . '.mo',
    ] as $own) {
      if (self::exists($own)) {
        $files[] = $own;
      }
    }
    // 2. the plugin's own files, then PRO's
    $used = [];
    foreach (self::dirs() as $dir => $prefix) {
      $use = self::bestLocale($locale, self::localesIn((string) $dir, (string) $prefix));
      if ($use !== '') {
        $files[] = $dir . $prefix . '-' . $use . '.mo';
        $used[] = $use;
      }
    }
    // 3. the WordPress.org language pack of the slug, only for what the files above lack
    $lang = strtolower((string) strtok($locale, '_'));
    foreach (array_unique(array_merge([$locale, (string) determine_locale()], $used)) as $pack) {
      $mo = WP_LANG_DIR . '/plugins/' . self::DOMAIN . '-' . $pack . '.mo';
      if (strtolower((string) strtok($pack, '_')) === $lang && self::exists($mo)) {
        $files[] = $mo;
        break;
      }
    }
    return $files;
  }

  /**
   * Loads the text domain in the plugin's language. Everything is kept under WordPress's current locale (only the
   * files differ), so WordPress's own strings and its language stay as they are.
   */
  public static function load(): void
  {
    $current = (string) determine_locale();
    // not "reloadable": a WordPress.org pack loaded just in time before (an early __()) leaves, so it cannot come first
    unload_textdomain(self::DOMAIN);
    unload_textdomain(self::OLD_DOMAIN);
    $loaded = false;
    foreach (self::files(self::locale()) as $file) {
      $loaded = load_textdomain(self::DOMAIN, $file, $current) || $loaded;
    }
    if (!$loaded) {
      // English, or a language without files: no file of WordPress's language may fill the gap just in time
      $GLOBALS['l10n'][self::DOMAIN] = new NOOP_Translations();
    }
    // the old domain: the same translations (an older PRO, themes, snippets)
    $GLOBALS['l10n'][self::OLD_DOMAIN] = $GLOBALS['l10n'][self::DOMAIN];
  }
}

// After after_setup_theme (so no "loaded too early" notice), before widgets_init (init, priority 1)
add_action('init', ['SupsysticTablesI18n', 'load'], 0);
// switch_to_locale() reloads every domain just in time: this order again
add_action('change_locale', ['SupsysticTablesI18n', 'load']);

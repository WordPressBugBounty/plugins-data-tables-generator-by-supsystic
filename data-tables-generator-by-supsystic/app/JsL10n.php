<?php

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Data Tables: the texts the plugin's own scripts show, in the site's (front) or the user's (admin) language.
 *
 * The plugin's language: app/I18n.php (Settings › Plugin language).
 *
 * The scripts call dtgsT('Save'), dtgsTf('Delete %s?', name) and dtgsTn('%d row', '%d rows', n). Their texts are
 * listed in app/js-strings.php (generated from the scripts, see _work/fix/data-tables/i18n) as __() / _n_noop()
 * calls, so they are in the .pot and come back translated here. Before the first Data Tables script of a page this
 * prints one small object with the texts that differ from English and the three functions (in English only the
 * functions). Admin pages get the admin texts, the site only what visitors see. PRO adds its own list
 * (supsystic_tables_js_l10n_files).
 */
final class SupsysticTablesJsL10n
{
  /** @var bool[] admin / front already printed */
  private static $printed = [];

  /** The lists of texts: app/js-strings.php of Data Tables and of Data Tables PRO */
  private static function lists(): array
  {
    $files = (array) apply_filters('supsystic_tables_js_l10n_files', [dirname(__FILE__) . '/js-strings.php']);
    $all = [];
    foreach ($files as $file) {
      if (is_string($file) && is_readable($file)) {
        $list = include $file;
        if (is_array($list)) {
          $all[] = $list;
        }
      }
    }
    return $all;
  }

  /** [texts, plurals] that differ from English, for 'admin' or 'front' */
  public static function data(string $where): array
  {
    $texts = [];
    $plurals = [];
    foreach (self::lists() as $list) {
      foreach ((array) ($list[$where] ?? []) as $english => $translated) {
        if (is_string($translated) && $translated !== (string) $english) {
          $texts[(string) $english] = $translated;
        }
      }
      foreach ((array) ($list[$where . '_plural'] ?? []) as $noop) {
        if (!is_array($noop) || !isset($noop['singular'], $noop['plural'])) {
          continue;
        }
        // one text per CLDR plural category (Intl.PluralRules in the browser): 0, 1, 2, 3, 11 and 100 stand for
        // zero / one / two / few / many / other in every language WordPress uses
        $forms = [];
        $changed = false;
        foreach (['zero' => 0, 'one' => 1, 'two' => 2, 'few' => 3, 'many' => 11, 'other' => 100] as $category => $n) {
          $forms[$category] = translate_nooped_plural($noop, $n);
          $changed = $changed || $forms[$category] !== ($n === 1 ? $noop['singular'] : $noop['plural']);
        }
        if ($changed) {
          $plurals[$noop['singular'] . "\x04" . $noop['plural']] = $forms;
        }
      }
    }
    return [$texts, $plurals];
  }

  public static function script(string $where): string
  {
    [$texts, $plurals] = self::data($where);
    if ($where === 'admin') {
      // admin pages show tables too (previews, the editor): the visitors' texts as well
      [$frontTexts, $frontPlurals] = self::data('front');
      $texts += $frontTexts;
      $plurals += $frontPlurals;
    }
    $locale = str_replace('_', '-', SupsysticTablesI18n::locale());
    $json = static function ($v) {
      return (string) wp_json_encode((object) $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    };
    return 'window.dtgsI18n=Object.assign(window.dtgsI18n||{},' . $json($texts) . ');'
      . 'window.dtgsI18nPlural=Object.assign(window.dtgsI18nPlural||{},' . $json($plurals) . ');'
      . 'window.dtgsI18nLocale=' . wp_json_encode($locale) . ';'
      . '(function(w){if(w.dtgsT)return;var own=Object.prototype.hasOwnProperty;'
      . 'function fmt(s,a){var i=0;return String(s).replace(/%(\d+)\$[sd]|%[sd]/g,function(x,n){var v=n?a[n-1]:a[i++];return v===undefined?x:String(v);});}'
      . 'w.dtgsT=function(s){var m=w.dtgsI18n||{};return own.call(m,s)?m[s]:s;};'
      . 'w.dtgsTf=function(s){return fmt(w.dtgsT(s),[].slice.call(arguments,1));};'
      . 'w.dtgsTn=function(s,p,n){var f=(w.dtgsI18nPlural||{})[s+"\u0004"+p],c=n===1?"one":"other",t;'
      . 'if(f){try{c=new Intl.PluralRules(w.dtgsI18nLocale||"en").select(n);}catch(e){}t=f[c]||f.other;}else{t=n===1?s:p;}'
      . 'return fmt(t,[n].concat([].slice.call(arguments,3)));};})(window);';
  }

  /** The admin texts for wp.i18n.setLocaleData() (Jed 1.x data of the domain), empty in English */
  public static function localeData(): array
  {
    [$texts] = self::data('admin');
    if (!$texts) {
      return [];
    }
    $data = ['' => ['domain' => SupsysticTablesI18n::DOMAIN, 'lang' => str_replace('_', '-', SupsysticTablesI18n::locale())]];
    foreach ($texts as $english => $translated) {
      $data[$english] = [$translated];
    }
    return $data;
  }

  private static function printOnce(string $where): void
  {
    if (!empty(self::$printed[$where])) {
      return;
    }
    self::$printed[$where] = true;
    echo '<script id="dtgs-i18n-' . esc_attr($where) . '">' . self::script($where) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded data and a fixed script
  }

  /** A script handle of Data Tables (free or PRO) */
  public static function isOwnHandle(string $handle): bool
  {
    return (bool) preg_match('/^(supsystic-tables|supsystic-pricing|supsystic-settings|supsystic-license|supsystic-tooltipster|st-|tbl-|tables[-.]|core\.pro\.js|dtgs)/', $handle);
  }

  /**
   * WordPress is about to print a batch of scripts (head or footer, also one queued late by a table): the texts go
   * first when a Data Tables script is in it, once per page
   */
  public static function beforeScripts($handles)
  {
    foreach ((array) $handles as $handle) {
      if (is_string($handle) && self::isOwnHandle($handle)) {
        self::printOnce(is_admin() ? 'admin' : 'front');
        break;
      }
    }
    return $handles;
  }
}

add_filter('print_scripts_array', ['SupsysticTablesJsL10n', 'beforeScripts'], 1);

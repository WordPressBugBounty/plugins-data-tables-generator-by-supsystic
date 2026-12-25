<?php

class SupsysticTables_Settings_Controller extends SupsysticTables_Core_BaseController
{
  /**
   * @return RscDtgs_Http_Response
   */
  public function indexAction()
  {
    wp_enqueue_style('supsystic-tables-settings-index-css');
    wp_enqueue_script('supsystic-tables-settings-index-js');

    $templates = $this->getModule('settings')->getTemplatesAliases();
    $settings = get_option($this->getConfig()->get('db_prefix') . 'settings');

    try {
      return $this->response($templates['settings.index'], ['settings' => $settings, 'wpRoles' => wp_roles()->role_names] + $this->languageData());
    } catch (Throwable $e) {
      return $this->response('error.twig', ['exception' => $e]);
    }
  }
  /**
   * Settings › Plugin language: the languages (English + every file in app/langs), the chosen one ('' = Default) and
   * what Default means for this user now (their WordPress language if the plugin has it, else English)
   */
  private function languageData()
  {
    if (!class_exists('SupsysticTablesI18n')) {
      return ['pluginLanguages' => []];
    }
    $languages = SupsysticTablesI18n::languages();
    $auto = SupsysticTablesI18n::bestLocale((string) determine_locale(), array_keys($languages));
    return [
      'pluginLanguages' => $languages,
      'pluginLanguage' => SupsysticTablesI18n::setting(),
      'pluginLanguageAuto' => $auto !== '' ? $languages[$auto] : $languages['en_US'],
    ];
  }

  /**
   * @return RscDtgs_Http_Response
   */
  public function getSettingsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $settings = get_option($this->getConfig()->get('db_prefix') . 'settings');
    return $this->response(RscDtgs_Http_Response::AJAX, array_merge(['settings' => $settings], ['success' => true]));
  }
  public function saveSettingsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      die();
    }
    $optionsName = $this->getConfig()->get('db_prefix') . 'settings';
    $currentSettings = get_option($optionsName);
    $settings = $request->post->get('settings', []);

    if (!is_array($currentSettings)) {
      $currentSettings = [];
    }
    if (!is_array($settings)) {
      $settings = [];
    }

    // Only administrators change who may use the plugin: for the others the saved roles stay (or stay empty)
    if (!current_user_can('manage_options')) {
      if (!empty($currentSettings['access_roles'])) {
        $settings['access_roles'] = $currentSettings['access_roles'];
      } else {
        unset($settings['access_roles']);
      }
    }

    // The plugin's language (app/I18n.php): only administrators change it, and only to a language the plugin has
    $language = class_exists('SupsysticTablesI18n') ? SupsysticTablesI18n::clean($settings['plugin_language'] ?? '') : '';
    if (!current_user_can('manage_options')) {
      $language = isset($currentSettings['plugin_language']) ? (string) $currentSettings['plugin_language'] : '';
    } elseif ($language !== '' && !isset(SupsysticTablesI18n::languages()[$language])) {
      $language = '';
    }
    $settings['plugin_language'] = $language;

    // array_diff()/array_intersect() cast sub-array elements to string for
    // comparison, which triggers "Array to string conversion" (not silenced
    // by @ for this specific case), so compare with a type-safe callback.
    $compareValues = function ($a, $b) {
      if (is_array($a) || is_array($b)) {
        return $a == $b ? 0 : 1;
      }
      return strcmp((string) $a, (string) $b);
    };
    $diff = array_udiff($settings, $currentSettings, $compareValues);
    $intersect = array_uintersect($settings, $currentSettings, $compareValues);
    $merge = array_merge($intersect, $diff);

    update_option($optionsName, $merge);
    return $this->redirect($this->generateUrl('settings'));
  }
}

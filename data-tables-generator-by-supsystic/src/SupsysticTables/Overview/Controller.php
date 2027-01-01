<?php
/**
 * The Overview: what to make, what was made last, what the plugin can do, What's new of the latest version.
 * The same page as the Overview of Photo Gallery by Supsystic.
 */
class SupsysticTables_Overview_Controller extends SupsysticTables_Core_BaseController
{
  /** The version whose What's new strip the user closed */
  const NEWS_META = 'dtgs_news_closed';

  public function indexAction(RscDtgs_Http_Request $request)
  {
    $overview = $this->getEnvironment()->getModule('overview');
    $server = $this->getServerSettings();
    $issues = count(array_filter($server, function ($row) {
      return !empty($row['error']);
    }));
    $changelog = $this->getChangelog();

    return $this->response('@overview/index.twig', [
      'serverSettings' => $server,
      'serverIssues' => $issues,
      /* translators: %d: how many server settings need a look */
      'serverText' => $issues ? sprintf(_n('Server check: %d thing to look at', 'Server check: %d things to look at', $issues, 'data-tables-generator-by-supsystic'), $issues) : $this->translate('Server check: all good'),
      'showProOffer' => $overview->showProOffer(),
      'pricing' => $overview->showProOffer() ? $overview->getPricingHtml() : '',
      'counts' => $this->getCounts(),
      'recent' => $this->getRecent(4),
      'license' => $this->getLicense(),
      'changelog' => $changelog,
      // the What's new strip of the latest version until the user closes it; a new version brings it back
      'newsClosed' => $changelog && (string) get_user_meta(get_current_user_id(), self::NEWS_META, true) === $changelog[0]['version'],
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce('dtgs_nonce'),
    ]);
  }

  /**
   * The cross of the What's new strip: closed for this version, it comes back with the next one.
   * @param RscDtgs_Http_Request $request
   * @return RscDtgs_Http_Response
   */
  public function closeNewsAction(RscDtgs_Http_Request $request)
  {
    if (!$this->_checkNonce($request)) {
      return $this->ajaxError($this->translate('Not allowed.'));
    }
    $version = (string) $request->post->get('version', '');
    if (!preg_match('/^\d+(?:\.\d+){1,3}$/', $version)) {
      return $this->ajaxError($this->translate('Unknown version.'));
    }
    update_user_meta(get_current_user_id(), self::NEWS_META, $version);

    return $this->ajaxSuccess();
  }

  /**
   * How many tables of every kind the site has.
   * @return array
   */
  protected function getCounts()
  {
    global $wpdb;
    $table = $wpdb->prefix . $this->getConfig()->get('db_prefix') . 'tables';
    $rows = (array) $wpdb->get_results("SELECT table_type, COUNT(*) AS n FROM `{$table}` GROUP BY table_type", ARRAY_A);
    $counts = ['all' => 0, 'data' => 0, 'pricing' => 0, 'woo' => 0];
    foreach ($rows as $row) {
      $n = (int) $row['n'];
      $counts['all'] += $n;
      if ($row['table_type'] === 'pricing_table') {
        $counts['pricing'] += $n;
      } elseif ($row['table_type'] === 'woo_product_table') {
        $counts['woo'] += $n;
      } else {
        $counts['data'] += $n;
      }
    }

    return $counts;
  }

  /**
   * The tables made last: the name, the kind, the first cells of a data table for its picture, and the editor.
   * @param int $limit
   * @return array
   */
  protected function getRecent($limit)
  {
    global $wpdb;
    $prefix = $wpdb->prefix . $this->getConfig()->get('db_prefix');
    $tables = (array) $wpdb->get_results($wpdb->prepare("SELECT id, title, table_type, created_at FROM `{$prefix}tables` ORDER BY id DESC LIMIT %d", (int) $limit));
    $kinds = ['pricing_table' => 'pricing', 'woo_product_table' => 'woo'];
    $out = [];
    foreach ($tables as $row) {
      $kind = isset($kinds[$row->table_type]) ? $kinds[$row->table_type] : 'data';
      $time = strtotime((string) $row->created_at);
      $out[] = [
        'id' => (int) $row->id,
        'title' => html_entity_decode((string) $row->title, ENT_QUOTES, 'UTF-8'),
        'kind' => $kind,
        'cells' => $kind === 'data' ? $this->getPreviewCells((int) $row->id, $prefix . 'rows') : [],
        /* translators: %s: how long ago, e.g. 2 hours */
        'when' => $time > 0 ? sprintf($this->translate('%s ago'), human_time_diff($time, current_time('timestamp'))) : '',
        'edit' => $this->generateUrl('tables', 'view', ['id' => (int) $row->id]),
      ];
    }

    return $out;
  }

  /**
   * The first rows and columns of a data table as plain text, for the small picture of its card.
   * @param int $id
   * @param string $rowsTable
   * @return array rows of cells
   */
  protected function getPreviewCells($id, $rowsTable)
  {
    global $wpdb;
    $rows = (array) $wpdb->get_col($wpdb->prepare("SELECT data FROM `{$rowsTable}` WHERE table_id = %d ORDER BY id LIMIT 5", $id));
    $out = [];
    foreach ($rows as $data) {
      $row = @unserialize((string) $data, ['allowed_classes' => false]);
      $cells = is_array($row) && isset($row['cells']) && is_array($row['cells']) ? array_slice(array_values($row['cells']), 0, 4) : [];
      $line = [];
      foreach ($cells as $cell) {
        $value = '';
        if (is_array($cell)) {
          $value = isset($cell['fv']) && $cell['fv'] !== '' && $cell['fv'] !== null ? $cell['fv'] : (isset($cell['d']) ? $cell['d'] : '');
        }
        $value = trim(wp_strip_all_tags(html_entity_decode((string) (is_scalar($value) ? $value : ''), ENT_QUOTES, 'UTF-8')));
        $line[] = function_exists('mb_substr') ? mb_substr($value, 0, 18) : substr($value, 0, 18);
      }
      if ($line) {
        $out[] = $line;
      }
    }

    return $out;
  }

  /**
   * What's new: the Changelog of readme.txt, newest first. "= 1.18.3 — December 25, 2026 =", maybe a line about the
   * version, then "* New: ..." items; the year lines ("= 2026 =") are left out.
   * @return array version, date, summary, items (tag, key, text)
   */
  protected function getChangelog()
  {
    $file = dirname(__FILE__, 4) . '/readme.txt';
    $text = is_readable($file) ? (string) file_get_contents($file) : '';
    $start = strpos($text, '== Changelog ==');
    if ($start === false) {
      return [];
    }
    $text = substr($text, $start + 15);
    $end = strpos($text, "\n== ");
    $text = $end === false ? $text : substr($text, 0, $end);
    $tags = ['New' => $this->translate('New'), 'Improved' => $this->translate('Improved'), 'Fixed' => $this->translate('Fixed'),
      'Now free' => $this->translate('Now free'), 'Security' => $this->translate('Security'), 'Updated' => $this->translate('Updated')];
    $out = [];
    foreach (preg_split('/\r?\n/', $text) as $line) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      if (preg_match('/^=\s*(\d+(?:\.\d+)+)\s*(?:[—–-]\s*(.+?))?\s*=$/u', $line, $m)) {
        $out[] = ['version' => $m[1], 'date' => isset($m[2]) ? $m[2] : '', 'summary' => '', 'items' => []];
        continue;
      }
      if (!$out || preg_match('/^=.*=$/', $line)) {
        continue;
      }
      $last = count($out) - 1;
      if (strpos($line, '* ') === 0) {
        $item = trim(substr($line, 2));
        $tag = '';
        if (preg_match('/^([A-Za-z ]{2,12}):\s+(.+)$/', $item, $m) && isset($tags[$m[1]])) {
          $tag = $m[1];
          $item = $m[2];
        }
        $out[$last]['items'][] = ['tag' => $tag ? $tags[$tag] : '', 'key' => strtolower(str_replace(' ', '-', $tag)), 'text' => ucfirst($item)];
      } elseif ($out[$last]['summary'] === '' && !$out[$last]['items']) {
        $out[$last]['summary'] = $line;
      }
    }
    // a version without its own line about it: the first item says it in the strip
    foreach ($out as $i => $version) {
      if ($version['summary'] === '' && $version['items']) {
        $out[$i]['summary'] = $version['items'][0]['text'];
      }
    }

    return $out;
  }

  /**
   * The state of the PRO license for the top of the page: active and the days left, or nothing.
   * @return array|null
   */
  protected function getLicense()
  {
    $env = $this->getEnvironment();
    $license = $env->isPro() ? $env->getModule('license') : null;
    if (!$license || !method_exists($license, 'getHelper') || !method_exists($license, 'getOptions')) {
      return null;
    }
    $helper = $license->getHelper();
    if (!is_object($helper) || !method_exists($helper, 'getLicenseInfo')) {
      return null;
    }
    $info = (array) $helper->getLicenseInfo($license->getOptions());
    $end = !empty($info['date_end']) ? strtotime((string) $info['date_end']) : 0;
    $days = $end ? max(0, (int) round(($end - strtotime(date('Y-m-d'))) / DAY_IN_SECONDS)) : null;

    return [
      'state' => isset($info['state']) ? (string) $info['state'] : '',
      'days' => $days,
      /* translators: %d: days to the end of the PRO license */
      'text' => $days !== null ? sprintf(_n('PRO active · %d day left', 'PRO active · %d days left', $days, 'data-tables-generator-by-supsystic'), $days) : $this->translate('PRO active'),
      'url' => $this->generateUrl('license'),
    ];
  }

  protected function getServerSettings()
  {
    global $wpdb;

    $settings = [
      'Operating System' => ['value' => PHP_OS],
      'PHP Version' => ['value' => PHP_VERSION],
      'Server Software' => ['value' => isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : ''],
      'MySQL version' => ['value' => method_exists($wpdb, 'db_server_info') ? (string) $wpdb->db_server_info() : $this->translate('No detected')],
      'MySQLi driver' => ['value' => $wpdb->use_mysqli ? 'Yes' : 'No'],
      'PHP Allow URL Fopen' => ['value' => ini_get('allow_url_fopen') ? 'Yes' : 'No'],
      'PHP Memory Limit' => ['value' => ini_get('memory_limit')],
      'PHP Max Post Size' => ['value' => ini_get('post_max_size')],
      'PHP Max Upload Filesize' => ['value' => ini_get('upload_max_filesize')],
      'PHP Max Script Execute Time' => ['value' => ini_get('max_execution_time')],
      'PHP EXIF Support' => ['value' => extension_loaded('exif') ? 'Yes' : 'No'],
      'PHP EXIF Version' => ['value' => phpversion('exif')],
      'PHP XML Support' => ['value' => extension_loaded('libxml') ? 'Yes' : 'No', 'error' => !extension_loaded('libxml')],
      'PHP CURL Support' => ['value' => extension_loaded('curl') ? 'Yes' : 'No', 'error' => !extension_loaded('curl')],
    ];

    return $settings;
  }
}

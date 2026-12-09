<?php
class SupsysticTables_Overview_Controller extends SupsysticTables_Core_BaseController
{
  public function indexAction(RscDtgs_Http_Request $request)
  {
    $serverSettings = $this->getServerSettings();

    return $this->response('@overview/index.twig', [
      'serverSettings' => $serverSettings,
      'showProOffer' => $this->getEnvironment()->getModule('overview')->showProOffer(),
      'pricing' => $this->getEnvironment()->getModule('overview')->showProOffer() ? $this->getEnvironment()->getModule('overview')->getPricingHtml() : '',
    ]);
  }

  protected function getServerSettings()
  {
    global $wpdb;

    $phpVersion = phpversion();
    $settings = [
      'Operating System' => ['value' => PHP_OS],
      'PHP Version' => ['value' => PHP_VERSION],
      'Server Software' => ['value' => sanitize_text_field($_SERVER['SERVER_SOFTWARE'])],
      'MySQL version' => ['value' => $this->translate('No detected')],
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

    if (function_exists('mysqli_get_server_info') && function_exists('mysqli_connect')) {
      $settings['MySQL version']['value'] = @mysqli_get_server_info(@mysqli_connect(DB_HOST, DB_USER, DB_PASSWORD));
    }

    return $settings;
  }

}

<?php
/**
 * Supsystic pricing component (2026-12-02): renders the plugin price matrix of supsystic.com (licence switch,
 * "1 Year" and "Lifetime" cards with the renewal line, Buy Now, guarantee) and the Bundle block under it, from a
 * JSON config (configs/<plugin>.json + configs/bundle.json). Pair it with sup-pricing.css and sup-pricing.js.
 * Needs WordPress (its texts go through gettext), safe to include from several plugins.
 *
 *   require_once __DIR__ . '/pricing-component/sup-pricing.php';
 *   echo sup_pr_render_file(__DIR__ . '/pricing-component/configs/dt.json');
 *
 * Args (third parameter of sup_pr_render, second of sup_pr_render_file):
 *   tier       1 | 5 | 100   start tier (default: config "defaultTier", else 1)
 *   id         unique id of the block (default: sup-pr-<plugin>-N)
 *   heading    false to drop the "Licensing / Choose your licence..." heading (default true)
 *   eyebrow, title, sub   override the heading texts (e.g. title "Get Data Tables PRO" in Pricing Table)
 *   coupon     coupon code added to the plugin's buy links (default: config "coupon")
 *   badge      text of a small badge on the plugin cards, e.g. "20% off with code PTFREE20" (default none)
 *   bundle     false to leave the Bundle block out (default: config "bundle")
 */
if (!function_exists('sup_pr_render')) {

  function sup_pr_e($s)
  {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
  }

  function sup_pr_buy_url($pid, $coupon = '')
  {
    $url = 'https://supsystic.com/?mod=user&action=addToCart&pid=' . (int) $pid;
    if ($coupon !== '') {
      $url .= '&coupon=' . rawurlencode($coupon);
    }
    return $url;
  }

  function sup_pr_money($n, $cur = '$')
  {
    return $cur . number_format((float) $n, 0, '.', ',');
  }

  function sup_pr_icons()
  {
    return [
      'user' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg>',
      'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="3.2"/><circle cx="4.8" cy="10" r="2.3"/><circle cx="19.2" cy="10" r="2.3"/><path d="M6.5 20c0-3.3 2.5-5.5 5.5-5.5s5.5 2.2 5.5 5.5"/><path d="M1.2 19c0-2.4 1.6-4 3.8-4"/><path d="M22.8 19c0-2.4-1.6-4-3.8-4"/></svg>',
      'building' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="3" width="10.5" height="18" rx="1"/><path d="M14 9h5.5a1 1 0 0 1 1 1v11H14"/><path d="M6.5 7h1.5M10 7h1.5M6.5 11h1.5M10 11h1.5M6.5 15h1.5M10 15h1.5M16.5 13h1.5M16.5 17h1.5"/><path d="M1.5 21h21"/></svg>',
      'tag' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 12.6V4a2 2 0 0 1 2-2h8.6a2 2 0 0 1 1.4.6l8.4 8.4a2 2 0 0 1 0 2.8l-8.6 8.6a2 2 0 0 1-2.8 0L2.6 14A2 2 0 0 1 2 12.6zM7.5 9a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z"/></svg>',
      'check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12.5l5 5L20 6.5"/></svg>',
      'shield' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.8l7.5 3v5.6c0 4.6-3.1 8.6-7.5 9.8-4.4-1.2-7.5-5.2-7.5-9.8V5.8z"/><path d="M8.8 12.2l2.2 2.2 4.2-4.6"/></svg>',
    ];
  }

  /** Renders the component from a plugin config file; configs/bundle.json is read from the same folder. */
  function sup_pr_render_file($configFile, array $args = [])
  {
    $cfg = json_decode((string) @file_get_contents($configFile), true);
    $bundle = json_decode((string) @file_get_contents(dirname($configFile) . '/bundle.json'), true);
    if (!is_array($cfg)) {
      return '';
    }
    return sup_pr_render($cfg, is_array($bundle) ? $bundle : [], $args);
  }

  function sup_pr_render(array $cfg, array $bundle = [], array $args = [])
  {
    static $n = 0;
    $n++;
    $I = sup_pr_icons();
    $cur = isset($cfg['currency']) ? (string) $cfg['currency'] : '$';
    $tier = (int) (isset($args['tier']) ? $args['tier'] : (isset($cfg['defaultTier']) ? $cfg['defaultTier'] : 1));
    if (!in_array($tier, [1, 5, 100], true)) {
      $tier = 1;
    }
    $id = isset($args['id']) ? (string) $args['id'] : 'sup-pr-' . preg_replace('/[^a-z0-9]/', '', (string) $cfg['plugin']) . '-' . $n;
    $coupon = isset($args['coupon']) ? (string) $args['coupon'] : (isset($cfg['coupon']) ? (string) $cfg['coupon'] : '');
    $badge = isset($args['badge']) ? (string) $args['badge'] : '';
    $withBundle = isset($args['bundle']) ? (bool) $args['bundle'] : !empty($cfg['bundle']);
    $licences = [
      1 => [__('Personal', 'data-tables-generator-by-supsystic'), __('1 site', 'data-tables-generator-by-supsystic'), __('1 Site License', 'data-tables-generator-by-supsystic'), 'user'],
      5 => [__('Multi-site', 'data-tables-generator-by-supsystic'), __('Up to 5 sites', 'data-tables-generator-by-supsystic'), __('Up to 5 Sites', 'data-tables-generator-by-supsystic'), 'users'],
      100 => [__('Agency', 'data-tables-generator-by-supsystic'), __('Up to 100 sites', 'data-tables-generator-by-supsystic'), __('Up to 100 sites', 'data-tables-generator-by-supsystic'), 'building'],
    ];

    $o = '<div class="sup-pr" id="' . sup_pr_e($id) . '" data-tier="' . $tier . '" data-plugin="' . sup_pr_e($cfg['plugin']) . '">';
    if (!isset($args['heading']) || $args['heading']) {
      $o .= '<div class="sup-pr-head"><div class="sup-pr-eyebrow">' . sup_pr_e(isset($args['eyebrow']) ? $args['eyebrow'] : __('Licensing', 'data-tables-generator-by-supsystic')) . '</div>'
        . '<h2 class="sup-pr-title">' . sup_pr_e(isset($args['title']) ? $args['title'] : __('Choose your licence and get started', 'data-tables-generator-by-supsystic')) . '</h2>'
        . '<p class="sup-pr-sub">' . sup_pr_e(isset($args['sub']) ? $args['sub'] : __('Flexible options for individuals, businesses and agencies.', 'data-tables-generator-by-supsystic')) . '</p></div>';
    }
    $o .= '<div class="sup-pr-tabs" role="tablist" aria-label="' . sup_pr_e(__('Licence', 'data-tables-generator-by-supsystic')) . '">';
    foreach ($licences as $t => $l) {
      $on = $t === $tier;
      $o .= '<button type="button" class="sup-pr-tab' . ($on ? ' is-active' : '') . '" role="tab" id="' . sup_pr_e($id . '-tab-' . $t) . '" aria-controls="' . sup_pr_e($id . '-panel-' . $t) . '" aria-selected="' . ($on ? 'true' : 'false') . '" data-sup-pr-tier="' . $t . '">'
        . '<span class="sup-pr-tab-icon">' . $I[$l[3]] . '</span><span><span class="sup-pr-tab-name">' . sup_pr_e($l[0]) . '</span><span class="sup-pr-tab-sites">' . sup_pr_e($l[1]) . '</span></span></button>';
    }
    $o .= '</div><p class="sup-pr-hint">' . sup_pr_e(__('Choose your licence first, then your term.', 'data-tables-generator-by-supsystic')) . '</p>';

    $features = function ($t) use ($licences, $I) {
      return '<ul class="sup-pr-features">'
        . '<li class="sup-pr-feature">' . $I['check'] . sup_pr_e($licences[$t][2]) . '</li>'
        . '<li class="sup-pr-feature">' . $I['check'] . sup_pr_e(__('All Pro Features', 'data-tables-generator-by-supsystic')) . '</li>'
        . '<li class="sup-pr-feature">' . $I['check'] . sup_pr_e(__('Premium Support', 'data-tables-generator-by-supsystic')) . '</li></ul>';
    };
    $badgeHtml = $badge !== '' ? '<span class="sup-pr-badge">' . $I['tag'] . sup_pr_e($badge) . '</span>' : '';

    foreach ($licences as $t => $l) {
      if (empty($cfg['tiers'][(string) $t])) {
        continue;
      }
      $row = $cfg['tiers'][(string) $t];
      $y = $row['year'];
      $f = $row['life'];
      $o .= '<div class="sup-pr-panel" role="tabpanel" id="' . sup_pr_e($id . '-panel-' . $t) . '" aria-labelledby="' . sup_pr_e($id . '-tab-' . $t) . '" data-sup-pr-panel="' . $t . '"' . ($t === $tier ? '' : ' hidden') . '><div class="sup-pr-grid">';
      $o .= '<div class="sup-pr-card sup-pr-year"><div class="sup-pr-card-head">' . sup_pr_e(__('1 Year', 'data-tables-generator-by-supsystic')) . '</div><div class="sup-pr-price">' . $badgeHtml
        . '<div class="sup-pr-amount-row"><span class="sup-pr-amount"><span class="sup-pr-cur">' . sup_pr_e($cur) . '</span>' . number_format((float) $y['price']) . '</span><span class="sup-pr-per">' . sup_pr_e(__('/ year', 'data-tables-generator-by-supsystic')) . '</span></div>'
        . '<div class="sup-pr-note">' . sprintf(/* translators: %s: price */ sup_pr_e(__('Renews at %s/year', 'data-tables-generator-by-supsystic')), sup_pr_money($y['renew'], $cur)) . '</div></div>'
        . $features($t)
        . '<div class="sup-pr-cta"><a class="sup-pr-btn" href="' . sup_pr_e(sup_pr_buy_url($y['pid'], $coupon)) . '" target="_blank" rel="noopener">' . sup_pr_e(__('Buy Now', 'data-tables-generator-by-supsystic')) . '</a><div class="sup-pr-guarantee">' . sup_pr_e(__('30-Day Money Back Guarantee', 'data-tables-generator-by-supsystic')) . '</div></div></div>';
      $o .= '<div class="sup-pr-card sup-pr-life"><div class="sup-pr-card-head">' . sup_pr_e(__('Lifetime', 'data-tables-generator-by-supsystic')) . '</div><div class="sup-pr-price">' . $badgeHtml
        . '<div class="sup-pr-amount-row"><span class="sup-pr-amount"><span class="sup-pr-cur">' . sup_pr_e($cur) . '</span>' . number_format((float) $f['price']) . '</span></div>'
        . '<div class="sup-pr-note">' . sup_pr_e(__('PRO features forever · updates and support for 2 years', 'data-tables-generator-by-supsystic')) . '</div>'
        . '<div class="sup-pr-note">' . sprintf(/* translators: %s: price */ sup_pr_e(__('Then %s/year for updates (optional)', 'data-tables-generator-by-supsystic')), sup_pr_money($f['updates'], $cur)) . '</div></div>'
        . $features($t)
        . '<div class="sup-pr-cta"><a class="sup-pr-btn" href="' . sup_pr_e(sup_pr_buy_url($f['pid'], $coupon)) . '" target="_blank" rel="noopener">' . sup_pr_e(__('Buy Now', 'data-tables-generator-by-supsystic')) . '</a><div class="sup-pr-guarantee">' . sup_pr_e(__('30-Day Money Back Guarantee', 'data-tables-generator-by-supsystic')) . '</div></div></div>';
      $o .= '</div></div>';
    }

    if ($withBundle && !empty($bundle['tiers'])) {
      $sizes = [1 => __('1 site', 'data-tables-generator-by-supsystic'), 5 => __('up to 5 sites', 'data-tables-generator-by-supsystic'), 100 => __('up to 100 sites', 'data-tables-generator-by-supsystic')];
      $o .= '<div class="sup-pr-bndl" role="region" aria-labelledby="' . sup_pr_e($id . '-bndl') . '"><div class="sup-pr-bndl-intro">'
        . '<div class="sup-pr-bndl-eyebrow">' . sup_pr_e(__('Bundle', 'data-tables-generator-by-supsystic')) . '</div>'
        . '<h3 class="sup-pr-bndl-title" id="' . sup_pr_e($id . '-bndl') . '">' . sup_pr_e(__($bundle['title'], 'data-tables-generator-by-supsystic')) . ' <span>' . sup_pr_e(__($bundle['titleAccent'], 'data-tables-generator-by-supsystic')) . '</span></h3>'
        . '<p class="sup-pr-bndl-sub">' . sup_pr_e(__($bundle['sub'], 'data-tables-generator-by-supsystic')) . '</p><ul class="sup-pr-bndl-chips" aria-label="' . sup_pr_e(__('Included PRO plugins', 'data-tables-generator-by-supsystic')) . '">';
      foreach ($bundle['chips'] as $c) {
        // a chip with a line about the product (CES) takes a row of its own: the name in its color, then the line
        $wide = !empty($c[3]);
        $label = $wide ? '<span><b>' . sup_pr_e($c[1]) . '</b> — ' . sup_pr_e(__($c[3], 'data-tables-generator-by-supsystic')) . '</span>' : sup_pr_e($c[1]);
        $o .= '<li class="sup-pr-bndl-chip' . ($wide ? ' is-wide' : '') . ($c[0] === (isset($cfg['current']) ? $cfg['current'] : '') ? ' is-current' : '') . '" style="--c:' . sup_pr_e($c[2]) . '">' . $label . '</li>';
      }
      $o .= '</ul><p class="sup-pr-bndl-safe">' . $I['shield'] . sup_pr_e(__('30-day money-back guarantee', 'data-tables-generator-by-supsystic')) . '</p></div>';
      foreach ($sizes as $t => $size) {
        if (empty($bundle['tiers'][(string) $t])) {
          continue;
        }
        $b = $bundle['tiers'][(string) $t];
        $o .= '<div class="sup-pr-bndl-opts" data-sup-pr-panel="' . $t . '"' . ($t === $tier ? '' : ' hidden') . '>'
          . '<div class="sup-pr-bndl-opt sup-pr-bndl-opt-year"><div class="sup-pr-bndl-name">' . sprintf(/* translators: %s: number of sites, e.g. up to 5 sites */ sup_pr_e(__('Bundle %s · 1 year', 'data-tables-generator-by-supsystic')), sup_pr_e($size)) . '</div>'
          . '<div class="sup-pr-bndl-price"><span class="sup-pr-bndl-cur">' . sup_pr_e($cur) . '</span><span class="sup-pr-bndl-num">' . number_format((float) $b['year']['price']) . '</span><span class="sup-pr-bndl-per">' . sup_pr_e(__('/ year', 'data-tables-generator-by-supsystic')) . '</span></div>'
          . '<p class="sup-pr-bndl-note">' . sprintf(/* translators: %s: price */ sup_pr_e(__('PRO features and updates for 1 year, renews at %s/year', 'data-tables-generator-by-supsystic')), sup_pr_money($b['year']['renew'], $cur)) . '</p>'
          . '<a class="sup-pr-bndl-btn sup-pr-bndl-btn-year" href="' . sup_pr_e(sup_pr_buy_url($b['year']['pid'])) . '" target="_blank" rel="noopener">' . sup_pr_e(__('Get the 1-year Bundle', 'data-tables-generator-by-supsystic')) . '</a></div>'
          . '<div class="sup-pr-bndl-opt sup-pr-bndl-opt-life"><div class="sup-pr-bndl-name">' . sprintf(/* translators: %s: number of sites, e.g. up to 5 sites */ sup_pr_e(__('Bundle %s · Lifetime', 'data-tables-generator-by-supsystic')), sup_pr_e($size)) . '</div>'
          . '<div class="sup-pr-bndl-price"><span class="sup-pr-bndl-cur">' . sup_pr_e($cur) . '</span><span class="sup-pr-bndl-num">' . number_format((float) $b['life']['price']) . '</span><span class="sup-pr-bndl-per">' . sup_pr_e(__('one-time', 'data-tables-generator-by-supsystic')) . '</span></div>'
          . '<p class="sup-pr-bndl-note">' . sprintf(/* translators: %s: price */ sup_pr_e(__('PRO features forever · updates and support for 2 years, then %s/year for updates (optional)', 'data-tables-generator-by-supsystic')), sup_pr_money($b['life']['updates'], $cur)) . '</p>'
          . '<a class="sup-pr-bndl-btn sup-pr-bndl-btn-life" href="' . sup_pr_e(sup_pr_buy_url($b['life']['pid'])) . '" target="_blank" rel="noopener">' . sup_pr_e(__('Get the Lifetime Bundle', 'data-tables-generator-by-supsystic')) . '</a></div>'
          . '</div>';
      }
      $o .= '</div>';
    }
    $o .= '</div>';
    return $o;
  }
}

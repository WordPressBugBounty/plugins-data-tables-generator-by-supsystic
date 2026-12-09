<?php

/**
 * Class SupsysticTables_Restapi_Options
 *
 * The table options an API client (the MCP server) may read and change: a map with the type, the allowed values and
 * the edition (free or PRO) of every option, and the code that reads and writes them in the format the editor saves.
 *
 * Security: data sources (Google Sheets, FTP, database, WooCommerce), custom JavaScript and editing the table on the
 * site are never changed through the API. The site owner sets them in the table editor. PROTECTED_PATHS lists them;
 * the PRO settings route refuses them too, so a client (or a compromised MCP server) can not make the site fetch
 * remote data, read other database tables or run scripts.
 */
class SupsysticTables_Restapi_Options
{
  /** Settings the API never changes (paths in the settings array). */
  const PROTECTED_PATHS = [
    'features.import',
    'source',
    'features.enable_after_table_loaded_script',
    'features.after_table_loaded_code',
    'features.after_table_loaded_script',
    'saveEditableFields',
    'markLastEditedCell',
    'useEditableFieldsForLoggedInOnly',
    'useEditableFieldsForCurRoles',
    'allowedFileTypes',
    'removeRows',
    'tableType',
  ];

  const PROTECTED_NOTE = 'Data sources (Google Sheets, FTP, database, WooCommerce), custom JavaScript and editing the table on the site are set by the site owner in the table editor; the API does not change them.';

  /** Column filter types and the keys each one takes (API name => stored name). */
  const FILTER_KEYS = [
    'common' => ['label' => 'label', 'placeholder' => 'placeholder'],
    'text' => ['match' => 'match', 'default_value' => 'defaultValue'],
    'select' => ['source' => 'source', 'sort' => 'sort', 'list' => 'list', 'separator' => 'separator', 'default_value' => 'defaultValue', 'counts' => 'counts'],
    'pills' => ['source' => 'source', 'sort' => 'sort', 'list' => 'list', 'separator' => 'separator', 'default_value' => 'defaultValue', 'counts' => 'counts', 'multiple' => 'multiple'],
    'multiselect' => ['source' => 'source', 'sort' => 'sort', 'list' => 'list', 'separator' => 'separator', 'default_value' => 'defaultValue', 'counts' => 'counts', 'logic' => 'logic'],
    'range' => ['slider' => 'slider', 'prefix' => 'prefix', 'suffix' => 'suffix', 'step' => 'step', 'min' => 'min', 'max' => 'max', 'default_min' => 'defaultMin', 'default_max' => 'defaultMax'],
    'date' => ['mode' => 'mode', 'format' => 'format', 'cell_format' => 'cellFormat', 'presets' => 'presets', 'default_preset' => 'defaultPreset'],
    'none' => [],
  ];

  const FILTER_ENUMS = [
    'match' => ['contains', 'starts', 'exact'],
    'source' => ['auto', 'list'],
    'sort' => ['asc', 'desc', 'table'],
    'logic' => ['any', 'all'],
    'mode' => ['date', 'datetime', 'time'],
    'default_preset' => ['today', 'yesterday', 'last7', 'last30', 'thisMonth', 'lastMonth', 'thisYear'],
  ];

  const FILTER_BOOLEANS = ['counts', 'multiple', 'slider', 'presets'];

  const COLOR_STYLES = [
    'header_background' => 'headerBackgroundColor',
    'header_text' => 'headerFontColor',
    'header_border' => 'headerBorderColor',
    'cell_background' => 'cellBackgroundColor',
    'cell_text' => 'cellFontColor',
    'outer_border' => 'externalBorderColor',
    'row_border' => 'rowBorderColor',
    'column_border' => 'columnBorderColor',
    'search_background' => 'searchBackgroundColor',
    'search_text' => 'searchFontColor',
    'search_border' => 'searchBorderColor',
  ];

  const SIZE_STYLES = [
    'header_font_size' => ['headerFontSize', 8, 40],
    'cell_font_size' => ['cellFontSize', 8, 40],
    'outer_border_width' => ['externalBorderWidth', 0, 10],
    'header_border_width' => ['headerBorderWidth', 0, 10],
    'row_border_width' => ['rowBorderWidth', 0, 10],
    'column_border_width' => ['columnBorderWidth', 0, 10],
  ];

  const FONT_STYLES = ['header_font' => 'headerFontFamily', 'cell_font' => 'cellFontFamily'];

  const LANGUAGE_KEYS = ['emptyTable', 'info', 'infoEmpty', 'infoFiltered', 'lengthMenu', 'search', 'previous', 'next', 'zeroRecords', 'exportLabel'];

  const EXPORT_FORMATS = ['csv', 'xls', 'xlsx', 'pdf', 'print', 'email'];

  const PDF_SIZES = ['auto', '4a0', '2a0', 'a0', 'folio', 'b', 'a', 'demy', 'royal'];

  /** @var object */
  private $environment;

  /**
   * @param object $environment
   */
  public function __construct($environment)
  {
    $this->environment = $environment;
  }

  /**
   * PRO is active with its licence: the PRO options can be set.
   * @return bool
   */
  public function isPro()
  {
    return (bool) $this->environment->isPro();
  }

  /**
   * Every option: name, group, edition, type, allowed values, description.
   * @return array
   */
  public function map()
  {
    $boolean = function ($name, $group, $path, $description, $edition = 'free') {
      return ['name' => $name, 'group' => $group, 'edition' => $edition, 'type' => 'boolean', 'path' => $path, 'description' => $description];
    };
    $integer = function ($name, $group, $path, $min, $max, $description, $edition = 'free') {
      return ['name' => $name, 'group' => $group, 'edition' => $edition, 'type' => 'integer', 'path' => $path, 'min' => $min, 'max' => $max, 'description' => $description];
    };
    $enum = function ($name, $group, $values, $description, $edition = 'free') {
      return ['name' => $name, 'group' => $group, 'edition' => $edition, 'type' => 'enum', 'values' => $values, 'description' => $description];
    };
    $other = function ($name, $group, $type, $description, $edition = 'free', $extra = []) {
      return array_merge(['name' => $name, 'group' => $group, 'edition' => $edition, 'type' => $type, 'description' => $description], $extra);
    };
    $presets = $this->presetNames();

    $map = [
      // Table parts
      $boolean('header', 'Table parts', 'elements.head', 'The first row(s) are the header of the table.'),
      $integer('header_rows', 'Table parts', 'headerRowsCount', 1, 10, 'How many rows the header has.') + ['default' => 1],
      $enum('footer', 'Table parts', ['none', 'repeat_header', 'last_rows'], 'none; repeat_header = the header again under the table; last_rows = the last footer_rows rows of the table are the footer.'),
      $integer('footer_rows', 'Table parts', 'footerRowsCount', 1, 10, 'How many rows the footer has (footer last_rows).') + ['default' => 1],
      $boolean('caption', 'Table parts', 'elements.caption', 'Show the table title above the table.'),
      $other('description', 'Table parts', 'string', 'Text above the table (simple HTML: links, bold). Empty = none.'),
      $other('signature', 'Table parts', 'string', 'Text under the table (simple HTML). Empty = none.'),
      $enum('auto_index', 'Table parts', ['off', 'first', 'new'], 'Row numbers: first = in the first column, new = in a new first column.'),
      // Features
      $boolean('paging', 'Features', 'features.paging', 'Split the rows into pages.'),
      $other('page_lengths', 'Features', 'string', 'Choices of rows per page, comma separated; the first is the default. Numbers or All, e.g. "10,25,50,All".'),
      $enum('pagination_size', 'Features', ['small', 'medium', 'large'], 'Size of the page buttons.'),
      $boolean('server_side_paging', 'Features', 'serverSideProcessing', 'Load each page from the server: for tables with thousands of rows. Needs paging.'),
      $boolean('sorting', 'Features', 'features.ordering', 'Visitors sort by a click on a column title. Tables with merged cells can not be sorted.'),
      $other('default_sort_column', 'Features', 'string', 'Column sorted when the page opens, as a letter (A, B, …); empty = keep the order of the rows.'),
      $enum('default_sort_order', 'Features', ['asc', 'desc'], 'Order of default_sort_column.'),
      $boolean('info', 'Features', 'features.info', 'Show "Showing 1 to 10 of 50 entries".'),
      $boolean('searching', 'Features', 'features.searching', 'Search box above the table.'),
      $integer('search_min_chars', 'Features', 'searching.minChars', 0, 10, 'Search starts after this many characters.') + ['default' => 0],
      $boolean('search_strict', 'Features', 'searching.strictMatching', 'Search matches whole values only.'),
      $boolean('search_hidden_columns', 'Features', 'searching.searchByHiddenField', 'Search also in hidden columns.'),
      $enum('column_search', 'Features', ['off', 'top', 'bottom', 'panel'], 'A search field for every column: top = under the column titles, bottom = in the footer, panel = a filter panel above the table (PRO). The filter type of each column is set with column_filters (PRO). Turns searching on.', 'free'),
      $boolean('column_search_labels', 'Features', 'searching.columnSearchShowLabel', 'Show the column title next to each column search field.'),
      $boolean('loader', 'Features', 'tableLoader.disable', 'Show a loading animation until the table is ready.'),
      // Layout
      $enum('responsive_mode', 'Layout', ['standard', 'auto_hide', 'hide_by_screen', 'scroll', 'off'], 'On small screens: standard; auto_hide = hide the columns that do not fit (a + opens them); hide_by_screen = columns per screen size from the editor; scroll = horizontal scroll; off. Fixed header and fixed columns need scroll or off.'),
      $boolean('fixed_header', 'Layout', 'fixedHeader', 'The header stays on top while the rows scroll inside fixed_height. Sets responsive_mode to scroll when needed and turns the header on.'),
      $boolean('fixed_footer', 'Layout', 'fixedFooter', 'The footer stays at the bottom while the rows scroll. Needs a footer.'),
      $integer('fixed_height', 'Layout', 'fixedHeight', 100, 3000, 'Height in px of the scroll area of fixed_header / fixed_footer.'),
      $integer('fixed_columns_left', 'Layout', 'fixedLeftColumnsCount', 0, 10, 'Columns on the left that stay while the table scrolls sideways (0 = none). Sets responsive_mode to scroll when needed.'),
      $integer('fixed_columns_right', 'Layout', 'fixedRightColumnsCount', 0, 10, 'Columns on the right that stay while the table scrolls sideways (0 = none).'),
      $boolean('auto_width', 'Layout', 'features.auto_width', 'Column widths follow the content; off = the widths set in the editor.'),
      $other('table_width', 'Layout', 'string', 'Width of the table: "100%", "800px" or "auto".'),
      $other('mobile_table_width', 'Layout', 'string', 'Width on phones: "100%", "600px" or "auto".'),
      // Look
      $enum('style_preset', 'Look', array_merge(['none'], array_keys($presets)), 'A ready design (colors, borders, header, controls). Free: ' . implode(', ', array_keys(array_filter($presets, function ($p) {
        return !$p['pro'];
      }))) . '; the other ' . count(array_filter($presets, function ($p) {
        return $p['pro'];
      })) . ' are PRO. none = the look of the theme. get_options_map lists them with names.'),
      $other('design', 'Look', 'object', 'Fine tuning of the design: {token: value}. Colors as #rrggbb, sizes as numbers (px), weights 400/500/600/700. Turns the design on; the tokens are in "design_tokens".'),
      $other('colors', 'Look', 'object', 'Header, cells, borders and search box: {' . implode(', ', array_merge(array_keys(self::COLOR_STYLES), array_keys(self::SIZE_STYLES))) . '}. Colors #rrggbb, sizes px. header_font and cell_font (font names) are PRO.'),
      $boolean('stripe', 'Look', 'styling.stripe', 'Every other row is shaded.'),
      $boolean('hover', 'Look', 'styling.hover', 'The row under the mouse is highlighted.'),
      $boolean('compact', 'Look', 'styling.compact', 'Smaller cell padding.'),
      $boolean('nowrap', 'Look', 'styling.nowrap', 'Cell text does not wrap.'),
      $boolean('highlight_sorted_column', 'Look', 'styling.order-column', 'The sorted column is highlighted.'),
      $enum('borders', 'Look', ['cell', 'row', 'none'], 'Borders around every cell, between rows only, or none.'),
      $integer('cell_max_height', 'Look', 'styling.cellMaxHeight', 0, 2000, 'Max cell height in px (0 = none).'),
      $integer('cell_max_width', 'Look', 'styling.cellMaxWidth', 0, 2000, 'Max cell width in px (0 = none).'),
      $boolean('paragraph_mode', 'Look', 'styling.paragraphMode', 'Line breaks in cells are shown as new lines.'),
      $other('custom_css', 'Look', 'string', 'CSS for this table; #supsystic-table-{id} is the table. No HTML.'),
      // Formats
      $other('currency_format', 'Formats', 'string', 'Format of currency cells, e.g. "$1,000.00", "1.000,00 €", "£1,000". Cells formatted as currency take it.'),
      $other('percent_format', 'Formats', 'string', 'Format of percent cells, e.g. "10.00%" or "10%".'),
      $other('number_format', 'Formats', 'string', 'Format of every number of the table, e.g. "1,000.00" or "1 000,00"; empty = numbers as typed.'),
      $other('date_format', 'Formats', 'string', 'Default date format (moment.js), e.g. "DD.MM.YYYY", "MM/DD/YYYY", "D MMM YYYY".'),
      // Texts
      $other('language', 'Texts', 'object', 'Texts of the table controls: {' . implode(', ', self::LANGUAGE_KEYS) . '}. Empty = the default text.'),
      // PRO
      $other('column_filters', 'PRO', 'object', 'Filters of the columns: {show_active: bool, narrow: bool, columns: {"B": {type, label, placeholder, …}}}. Types: text (match contains|starts|exact, default_value), select / pills / multiselect (source auto|list, list [values], sort asc|desc|table, separator, counts, default_value; pills multiple; multiselect logic any|all), range (slider, min, max, step, prefix, suffix, default_min, default_max), date (mode date|datetime|time, format, cell_format, presets, default_preset), none. A column set to null loses its filter. Turns searching and column_search on.', 'pro'),
      $other('export', 'PRO', 'list', 'Export buttons: ' . implode(', ', self::EXPORT_FORMATS) . '. [] = none.', 'pro'),
      $enum('export_position', 'PRO', ['before_table', 'after_table'], 'Where the export buttons are.', 'pro'),
      $boolean('export_only_visible', 'PRO', 'exportOnlyVisible', 'Export only the rows the visitor sees (search, filters, page).', 'pro'),
      $enum('pdf_orientation', 'PRO', ['portrait', 'landscape'], 'PDF page orientation.', 'pro'),
      $enum('pdf_paper_size', 'PRO', self::PDF_SIZES, 'PDF paper size.', 'pro'),
      $boolean('lightbox_images', 'PRO', 'styling.lightboxImg', 'Images in cells open in a lightbox.', 'pro'),
    ];

    return $map;
  }

  /**
   * The map as the API sends it (without internal paths), plus the design tokens and presets.
   * @return array
   */
  public function publicMap()
  {
    $options = array_map(function ($o) {
      unset($o['path']);
      return $o;
    }, $this->map());
    $tokens = [];
    foreach (SupsysticTables_Tables_ClassicDesign::fields() as $key => $field) {
      $tokens[$key] = array_filter(['label' => $field['label'], 'type' => $field['type'], 'default' => $field['default'], 'min' => $field['type'] === 'number' ? $field['min'] : null, 'max' => $field['type'] === 'number' ? $field['max'] : null, 'group' => $field['group']], function ($v) {
        return $v !== null;
      });
    }
    $presets = [];
    foreach ($this->presetNames() as $key => $p) {
      $presets[$key] = $p;
    }

    return [
      'pro_active' => $this->isPro(),
      'note' => self::PROTECTED_NOTE . ' Options marked "pro" need Data Tables PRO with an active licence.',
      'options' => $options,
      'design_tokens' => $tokens,
      'style_presets' => $presets,
    ];
  }

  /**
   * @return array key => [name, collection, tone, pro]
   */
  private function presetNames()
  {
    $tables = $this->environment->getModule('tables');
    $library = $tables && method_exists($tables, 'getClassicDesignPaletteLibrary') ? $tables->getClassicDesignPaletteLibrary() : SupsysticTables_Tables_ClassicDesign::presets();
    $out = [];
    foreach ($library as $key => $p) {
      $out[$key] = ['name' => isset($p['name']) ? $p['name'] : $key, 'collection' => isset($p['collection']) ? $p['collection'] : '', 'tone' => isset($p['tone']) ? $p['tone'] : '', 'pro' => !empty($p['pro'])];
    }

    return $out;
  }

  /**
   * @param string $name
   * @return array|null
   */
  private function option($name)
  {
    foreach ($this->map() as $o) {
      if ($o['name'] === $name) {
        return $o;
      }
    }

    return null;
  }

  // -------------------------------------------------------------------------
  // Read
  // -------------------------------------------------------------------------

  /**
   * The current value of every option.
   * @param array $settings
   * @param array $meta
   * @return array
   */
  public function read(array $settings, array $meta)
  {
    $out = [];
    foreach ($this->map() as $o) {
      $out[$o['name']] = $this->readOne($o, $settings, $meta);
    }

    return $out;
  }

  private function readOne(array $o, array $settings, array $meta)
  {
    $name = $o['name'];
    switch ($name) {
      case 'footer':
        return empty($settings['elements']['foot']) ? 'none' : (!empty($settings['customFooter']) ? 'last_rows' : 'repeat_header');
      case 'description':
        return isset($settings['elements']['descriptionText']) ? (string) $settings['elements']['descriptionText'] : '';
      case 'signature':
        return isset($settings['elements']['signatureText']) ? (string) $settings['elements']['signatureText'] : '';
      case 'auto_index':
        return isset($settings['autoIndex']) && in_array($settings['autoIndex'], ['first', 'new'], true) ? $settings['autoIndex'] : 'off';
      case 'page_lengths':
        return isset($settings['paginationMenuLength']) && $settings['paginationMenuLength'] !== '' ? (string) $settings['paginationMenuLength'] : '50,100,All';
      case 'pagination_size':
        $size = isset($settings['paginationSize']) ? str_replace('pagination-', '', (string) $settings['paginationSize']) : 'large';
        return in_array($size, ['small', 'medium', 'large'], true) ? $size : 'large';
      case 'default_sort_column':
        $col = isset($settings['sortingOrderColumn']) ? (int) $settings['sortingOrderColumn'] : 0;
        return $col > 0 ? $this->letters($col - 1) : '';
      case 'default_sort_order':
        return isset($settings['sortingOrder']) && $settings['sortingOrder'] === 'desc' ? 'desc' : 'asc';
      case 'column_search':
        if (empty($settings['searching']['columnSearch'])) {
          return 'off';
        }
        $pos = isset($settings['searching']['columnSearchPosition']) ? (string) $settings['searching']['columnSearchPosition'] : 'top';
        return in_array($pos, ['top', 'bottom', 'panel'], true) ? $pos : 'top';
      case 'loader':
        return empty($settings['tableLoader']['disable']);
      case 'responsive_mode':
        $modes = ['0' => 'standard', '1' => 'auto_hide', '4' => 'hide_by_screen', '2' => 'scroll', '3' => 'off'];
        $mode = isset($settings['responsiveMode']) ? (string) $settings['responsiveMode'] : '1';
        return isset($modes[$mode]) ? $modes[$mode] : 'auto_hide';
      case 'fixed_header':
      case 'fixed_footer':
        return !empty($settings[$o['path']]);
      case 'fixed_columns_left':
        return !empty($settings['fixedColumns']) ? (int) (isset($settings['fixedLeftColumnsCount']) ? $settings['fixedLeftColumnsCount'] : 1) : 0;
      case 'fixed_columns_right':
        return !empty($settings['fixedColumns']) ? (int) (isset($settings['fixedRightColumnsCount']) ? $settings['fixedRightColumnsCount'] : 0) : 0;
      case 'fixed_height':
        return isset($settings['fixedHeight']) && $settings['fixedHeight'] !== '' ? (int) $settings['fixedHeight'] : 400;
      case 'table_width':
        return $this->readWidth($settings, 'tableWidth', 'tableWidthType');
      case 'mobile_table_width':
        return $this->readWidth($settings, 'tableWidthMobile', 'tableWidthMobileType');
      case 'style_preset':
        if (empty($settings['classicDesign']['enabled'])) {
          return 'none';
        }
        return !empty($settings['classicDesign']['preset']) ? (string) $settings['classicDesign']['preset'] : 'custom';
      case 'design':
        $design = [];
        foreach (SupsysticTables_Tables_ClassicDesign::fields() as $key => $field) {
          $design[$key] = isset($settings['classicDesign'][$key]) && is_scalar($settings['classicDesign'][$key]) ? (string) $settings['classicDesign'][$key] : $field['default'];
        }
        return $design;
      case 'colors':
        $colors = [];
        foreach (array_merge(self::COLOR_STYLES, self::FONT_STYLES) as $api => $key) {
          $colors[$api] = isset($settings['styles'][$key]) ? (string) $settings['styles'][$key] : '';
        }
        foreach (self::SIZE_STYLES as $api => $def) {
          $colors[$api] = isset($settings['styles'][$def[0]]) && $settings['styles'][$def[0]] !== '' ? (int) $settings['styles'][$def[0]] : null;
        }
        $colors['enabled'] = !empty($settings['styles']['useCustomStyles']);
        return $colors;
      case 'borders':
        $border = isset($settings['styling']['border']) ? (string) $settings['styling']['border'] : '';
        return $border === 'row-border' ? 'row' : ($border === 'no-border' ? 'none' : 'cell');
      case 'cell_max_height':
      case 'cell_max_width':
        $v = $this->get($settings, $o['path']);
        return is_numeric($v) ? (int) $v : 0;
      case 'custom_css':
        return isset($meta['css']) ? (string) $meta['css'] : '';
      case 'currency_format':
        return isset($settings['currencyFormat']) ? (string) $settings['currencyFormat'] : '$1,000.00';
      case 'percent_format':
        return isset($settings['percentFormat']) ? (string) $settings['percentFormat'] : '10.00%';
      case 'number_format':
        return !empty($settings['useNumberFormat']) && isset($settings['numberFormat']) ? (string) $settings['numberFormat'] : '';
      case 'date_format':
        return isset($settings['dateFormat']) ? (string) $settings['dateFormat'] : 'DD.MM.YYYY';
      case 'language':
        $language = [];
        foreach (self::LANGUAGE_KEYS as $key) {
          $language[$key] = isset($settings['language'][$key]) ? (string) $settings['language'][$key] : '';
        }
        return $language;
      case 'column_filters':
        return $this->readFilters($settings);
      case 'export':
        return !empty($settings['features']['export']) ? array_values((array) $settings['features']['export']) : [];
      case 'export_position':
        return isset($settings['exportLinksPosition']) && $settings['exportLinksPosition'] === 'after_table' ? 'after_table' : 'before_table';
      case 'pdf_orientation':
        return isset($settings['pdfOrientation']) && $settings['pdfOrientation'] === 'landscape' ? 'landscape' : 'portrait';
      case 'pdf_paper_size':
        return isset($settings['pdfPaperSize']) && in_array($settings['pdfPaperSize'], self::PDF_SIZES, true) ? $settings['pdfPaperSize'] : 'auto';
    }
    if ($o['type'] === 'boolean') {
      return $this->get($settings, $o['path']) !== null && $this->get($settings, $o['path']) !== '';
    }
    if ($o['type'] === 'integer') {
      $v = $this->get($settings, $o['path']);
      return is_numeric($v) ? (int) $v : (isset($o['default']) ? $o['default'] : null);
    }

    return $this->get($settings, isset($o['path']) ? $o['path'] : $name);
  }

  private function readWidth(array $settings, $valueKey, $typeKey)
  {
    $type = isset($settings[$typeKey]) ? (string) $settings[$typeKey] : '%';
    if ($type === 'auto') {
      return 'auto';
    }
    $value = isset($settings[$valueKey]) && $settings[$valueKey] !== '' ? (string) $settings[$valueKey] : '100';

    return $value . ($type === 'px' ? 'px' : '%');
  }

  private function readFilters(array $settings)
  {
    $raw = isset($settings['searching']['columnFilters']) ? $settings['searching']['columnFilters'] : '';
    $config = is_string($raw) && $raw !== '' ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
    if (!is_array($config)) {
      return ['show_active' => true, 'narrow' => false, 'columns' => (object) []];
    }
    $columns = [];
    foreach (isset($config['columns']) && is_array($config['columns']) ? $config['columns'] : [] as $col => $filter) {
      if (!is_array($filter) || !is_numeric($col)) {
        continue;
      }
      $type = isset($filter['type']) ? (string) $filter['type'] : 'text';
      $out = ['type' => $type];
      $keys = array_merge(self::FILTER_KEYS['common'], isset(self::FILTER_KEYS[$type]) ? self::FILTER_KEYS[$type] : []);
      foreach ($keys as $api => $stored) {
        if (!array_key_exists($stored, $filter)) {
          continue;
        }
        $value = $filter[$stored];
        if ($api === 'list' && is_string($value)) {
          $value = array_values(array_filter(array_map('trim', explode("\n", $value)), 'strlen'));
        }
        $out[$api] = $value;
      }
      $columns[$this->letters((int) $col)] = $out;
    }

    return [
      'show_active' => !isset($config['showActive']) || (bool) $config['showActive'],
      'narrow' => !empty($config['narrow']),
      'columns' => $columns ? $columns : (object) [],
    ];
  }

  // -------------------------------------------------------------------------
  // Write
  // -------------------------------------------------------------------------

  /**
   * Applies option changes to the settings and meta of a table. Nothing is applied when any change is wrong.
   * @param array $settings
   * @param array $meta
   * @param array $changes name => value
   * @return array ['settings', 'meta', 'notes', 'errors', 'cell_formats' (formatType => format for the cells)]
   */
  public function apply(array $settings, array $meta, array $changes)
  {
    $errors = [];
    $notes = [];
    $cellFormats = [];
    $stylesChanged = false;

    foreach ($changes as $name => $value) {
      $name = (string) $name;
      $o = $this->option($name);
      if (!$o) {
        $errors[$name] = $this->isProtectedName($name) ? self::PROTECTED_NOTE : 'Unknown option. get_options_map lists the options.';
        continue;
      }
      if ($o['edition'] === 'pro' && !$this->isPro()) {
        $errors[$name] = 'Available in Data Tables PRO (with an active licence).';
        continue;
      }
      try {
        $this->applyOne($o, $value, $settings, $meta, $notes, $cellFormats, $stylesChanged);
      } catch (InvalidArgumentException $e) {
        $errors[$name] = $e->getMessage();
      }
    }

    if (!$errors) {
      $this->fixDependencies($settings, $changes, $notes);
      if ($stylesChanged) {
        $settings['styles']['useCustomStyles'] = 'on';
        $settings['styles']['customCss'] = $this->customCss($settings['styles']);
      }
    }

    return ['settings' => $settings, 'meta' => $meta, 'notes' => array_values(array_unique($notes)), 'errors' => $errors, 'cell_formats' => $cellFormats];
  }

  /**
   * The names an AI may try for the protected settings.
   * @param string $name
   * @return bool
   */
  private function isProtectedName($name)
  {
    return (bool) preg_match('/(^|_)(import\w*|google\w*|sheets?|ftp|database|db\w*|source|sql|woo\w*|script|javascript|js|custom_js|editable\w*|table_?type)(_|$)/i', $name);
  }

  private function applyOne(array $o, $value, array &$settings, array &$meta, array &$notes, array &$cellFormats, &$stylesChanged)
  {
    $name = $o['name'];
    switch ($name) {
      case 'footer':
        $value = $this->enumValue($o, $value);
        if ($value === 'none') {
          unset($settings['elements']['foot'], $settings['customFooter']);
        } else {
          $settings['elements']['foot'] = 'on';
          if ($value === 'last_rows') {
            $settings['customFooter'] = 'on';
          } else {
            unset($settings['customFooter']);
          }
        }
        return;
      case 'description':
      case 'signature':
        $text = $this->sanitizeHtml($this->stringValue($value, 2000));
        $settings['elements'][$name . 'Text'] = $text;
        if ($text === '') {
          unset($settings['elements'][$name]);
        } else {
          $settings['elements'][$name] = 'on';
        }
        return;
      case 'auto_index':
        $settings['autoIndex'] = $this->enumValue($o, $value);
        return;
      case 'page_lengths':
        $parts = array_map('trim', explode(',', $this->stringValue($value, 100)));
        foreach ($parts as $part) {
          if (!preg_match('/^(All|[1-9]\d{0,4})$/i', $part)) {
            throw new InvalidArgumentException('Give numbers or All, comma separated, e.g. "10,25,50,All".');
          }
        }
        $settings['paginationMenuLength'] = implode(',', array_map(function ($p) {
          return strtolower($p) === 'all' ? 'All' : $p;
        }, $parts));
        return;
      case 'pagination_size':
        $settings['paginationSize'] = 'pagination-' . $this->enumValue($o, $value);
        return;
      case 'default_sort_column':
        $text = strtoupper(trim($this->stringValue($value, 3)));
        if ($text === '') {
          $settings['sortingOrderColumn'] = '0';
          return;
        }
        if (!preg_match('/^[A-Z]{1,3}$/', $text)) {
          throw new InvalidArgumentException('Give a column letter (A, B, …) or an empty value.');
        }
        $settings['sortingOrderColumn'] = (string) ($this->columnIndex($text) + 1);
        return;
      case 'default_sort_order':
        $settings['sortingOrder'] = $this->enumValue($o, $value);
        return;
      case 'column_search':
        $value = $this->enumValue($o, $value);
        if ($value === 'panel' && !$this->isPro()) {
          throw new InvalidArgumentException('The filter panel is available in Data Tables PRO (with an active licence); top and bottom are free.');
        }
        if ($value === 'off') {
          unset($settings['searching']['columnSearch']);
        } else {
          $settings['searching']['columnSearch'] = 'on';
          $settings['searching']['columnSearchPosition'] = $value;
        }
        return;
      case 'loader':
        if ($this->boolValue($value)) {
          unset($settings['tableLoader']['disable']);
        } else {
          $settings['tableLoader']['disable'] = 'on';
        }
        return;
      case 'responsive_mode':
        $modes = ['standard' => '0', 'auto_hide' => '1', 'hide_by_screen' => '4', 'scroll' => '2', 'off' => '3'];
        $settings['responsiveMode'] = $modes[$this->enumValue($o, $value)];
        return;
      case 'fixed_columns_left':
      case 'fixed_columns_right':
        $settings[$o['path']] = (string) $this->intValue($o, $value);
        $left = isset($settings['fixedLeftColumnsCount']) ? (int) $settings['fixedLeftColumnsCount'] : 0;
        $right = isset($settings['fixedRightColumnsCount']) ? (int) $settings['fixedRightColumnsCount'] : 0;
        if (empty($settings['fixedColumns']) && $name === 'fixed_columns_right' && !isset($settings['fixedLeftColumnsCount'])) {
          $settings['fixedLeftColumnsCount'] = '0';
          $left = 0;
        }
        if ($left + $right > 0) {
          $settings['fixedColumns'] = 'on';
        } else {
          unset($settings['fixedColumns']);
        }
        return;
      case 'table_width':
        list($settings['tableWidth'], $settings['tableWidthType']) = $this->widthValue($value);
        return;
      case 'mobile_table_width':
        list($settings['tableWidthMobile'], $settings['tableWidthMobileType']) = $this->widthValue($value);
        return;
      case 'style_preset':
        $this->applyPreset($this->stringValue($value, 60), $settings);
        return;
      case 'design':
        $this->applyDesign($value, $settings);
        return;
      case 'colors':
        $this->applyColors($value, $settings);
        $stylesChanged = true;
        return;
      case 'borders':
        $borders = ['cell' => 'cell-border', 'row' => 'row-border', 'none' => 'no-border'];
        $settings['styling']['border'] = $borders[$this->enumValue($o, $value)];
        return;
      case 'cell_max_height':
      case 'cell_max_width':
        $n = $this->intValue($o, $value);
        $this->set($settings, $o['path'], $n > 0 ? (string) $n : '');
        return;
      case 'custom_css':
        $css = $this->stringValue($value, 20000);
        $meta['css'] = str_replace('<', '', html_entity_decode($css, ENT_QUOTES, 'UTF-8'));
        return;
      case 'currency_format':
      case 'percent_format':
        $format = $this->formatValue($value, $name === 'currency_format' ? '/\d/' : '/\d.*%|%.*\d/');
        $settings[$name === 'currency_format' ? 'currencyFormat' : 'percentFormat'] = $format;
        $cellFormats[$name === 'currency_format' ? 'currency' : 'percent'] = $format;
        return;
      case 'number_format':
        $text = trim($this->stringValue($value, 30));
        if ($text === '') {
          unset($settings['useNumberFormat']);
          $settings['numberFormat'] = '';
          return;
        }
        $settings['numberFormat'] = $this->formatValue($text, '/\d/');
        $settings['useNumberFormat'] = 'on';
        return;
      case 'date_format':
        $settings['dateFormat'] = $this->formatValue($value, '/[DMYHhms]/');
        return;
      case 'language':
        if (!is_array($value)) {
          throw new InvalidArgumentException('Give an object {key: text}.');
        }
        foreach ($value as $key => $text) {
          if (!in_array($key, self::LANGUAGE_KEYS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown text "%s". Known: %s.', $key, implode(', ', self::LANGUAGE_KEYS)));
          }
          $settings['language'][$key] = sanitize_text_field($this->stringValue($text, 300));
        }
        return;
      case 'column_filters':
        $this->applyFilters($value, $settings, $notes);
        return;
      case 'export':
        $list = is_array($value) ? array_values(array_unique(array_map('strval', $value))) : null;
        if ($list === null || array_diff($list, self::EXPORT_FORMATS)) {
          throw new InvalidArgumentException('Give a list of: ' . implode(', ', self::EXPORT_FORMATS) . '.');
        }
        if ($list) {
          $settings['features']['export'] = $list;
        } else {
          unset($settings['features']['export']);
        }
        return;
      case 'export_position':
        $settings['exportLinksPosition'] = $this->enumValue($o, $value);
        return;
      case 'pdf_orientation':
        $settings['pdfOrientation'] = $this->enumValue($o, $value);
        return;
      case 'pdf_paper_size':
        $settings['pdfPaperSize'] = $this->enumValue($o, $value);
        return;
    }
    if ($o['type'] === 'boolean') {
      if ($this->boolValue($value)) {
        $this->set($settings, $o['path'], 'on');
      } else {
        $this->remove($settings, $o['path']);
      }
      return;
    }
    if ($o['type'] === 'integer') {
      $this->set($settings, $o['path'], (string) $this->intValue($o, $value));
      return;
    }

    throw new InvalidArgumentException('This option can not be set.');
  }

  /**
   * Settings some options need: fixed header and columns need a scroll layout, a fixed header needs a header, column
   * search needs searching, server-side paging needs paging.
   */
  private function fixDependencies(array &$settings, array $changes, array &$notes)
  {
    $wantsFixed = (!empty($changes['fixed_header']) && $this->boolValue($changes['fixed_header']))
      || (!empty($changes['fixed_footer']) && $this->boolValue($changes['fixed_footer']))
      || (isset($changes['fixed_columns_left']) && (int) $changes['fixed_columns_left'] > 0)
      || (isset($changes['fixed_columns_right']) && (int) $changes['fixed_columns_right'] > 0);
    $mode = isset($settings['responsiveMode']) ? (string) $settings['responsiveMode'] : '1';
    if ($wantsFixed && !in_array($mode, ['2', '3'], true)) {
      $settings['responsiveMode'] = '2';
      $notes[] = 'responsive_mode is now scroll: fixed header, footer and columns work only with scroll or off.';
    }
    if (!empty($settings['fixedHeader']) && empty($settings['elements']['head'])) {
      $settings['elements']['head'] = 'on';
      $notes[] = 'header is now on: a fixed header needs the header row.';
    }
    if (!empty($settings['fixedFooter']) && empty($settings['elements']['foot'])) {
      $settings['elements']['foot'] = 'on';
      $notes[] = 'footer is now repeat_header: a fixed footer needs a footer.';
    }
    if (!empty($settings['searching']['columnSearch']) && empty($settings['features']['searching'])) {
      $settings['features']['searching'] = 'on';
      $notes[] = 'searching is now on: column search needs it.';
    }
    if (!empty($settings['serverSideProcessing']) && empty($settings['features']['paging'])) {
      $settings['features']['paging'] = 'on';
      $notes[] = 'paging is now on: server-side paging needs it.';
    }
    if (isset($changes['sorting']) && $this->boolValue($changes['sorting'])) {
      $notes[] = 'Tables with merged cells can not be sorted: there sorting stays off on the page.';
    }
  }

  private function applyPreset($key, array &$settings)
  {
    if ($key === 'none') {
      unset($settings['classicDesign']['enabled'], $settings['styles']['useCustomStyles']);
      return;
    }
    $tables = $this->environment->getModule('tables');
    $library = method_exists($tables, 'getClassicDesignPaletteLibrary') ? $tables->getClassicDesignPaletteLibrary() : SupsysticTables_Tables_ClassicDesign::presets();
    if (!isset($library[$key])) {
      throw new InvalidArgumentException('Unknown style preset. get_options_map lists them in style_presets.');
    }
    $palette = $library[$key];
    if (!empty($palette['pro']) && !$this->isPro()) {
      throw new InvalidArgumentException('This preset is available in Data Tables PRO (with an active licence). Free presets: ' . implode(', ', array_keys(SupsysticTables_Tables_ClassicDesign::presets())) . '.');
    }
    // As the editor applies a palette (tables.classic-design.js): styles + design values, custom styles on
    $styles = $palette['styles'];
    if (!$this->isPro()) {
      unset($styles['headerFontFamily'], $styles['cellFontFamily']);
    }
    $settings['styles'] = array_merge(isset($settings['styles']) && is_array($settings['styles']) ? $settings['styles'] : [], $styles, ['useCustomStyles' => 'on']);
    $settings['styles']['customCss'] = $this->customCss($settings['styles']);
    $settings['classicDesign'] = array_merge($palette['values'], ['enabled' => 'on', 'preset' => $key]);
  }

  private function applyDesign($value, array &$settings)
  {
    if (!is_array($value)) {
      throw new InvalidArgumentException('Give an object {token: value}.');
    }
    $fields = SupsysticTables_Tables_ClassicDesign::fields();
    $design = isset($settings['classicDesign']) && is_array($settings['classicDesign']) ? $settings['classicDesign'] : [];
    foreach ($fields as $key => $field) {
      if (!isset($design[$key])) {
        $design[$key] = $field['default'];
      }
    }
    foreach ($value as $key => $v) {
      if (!isset($fields[$key])) {
        throw new InvalidArgumentException(sprintf('Unknown design token "%s". get_options_map lists them in design_tokens.', $key));
      }
      $field = $fields[$key];
      $v = is_scalar($v) ? trim((string) $v) : '';
      if ($field['type'] === 'color') {
        if (!preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/iD', $v)) {
          throw new InvalidArgumentException(sprintf('%s: give a color as #rrggbb.', $key));
        }
        $v = strtolower($v);
      } elseif ($field['type'] === 'weight') {
        if (!in_array($v, ['400', '500', '600', '700'], true)) {
          throw new InvalidArgumentException(sprintf('%s: give 400, 500, 600 or 700.', $key));
        }
      } else {
        if (!is_numeric($v) || (float) $v < $field['min'] || (float) $v > $field['max']) {
          throw new InvalidArgumentException(sprintf('%s: give a number from %s to %s.', $key, $field['min'], $field['max']));
        }
        $v = (string) (0 + $v);
      }
      $design[$key] = $v;
    }
    $design['enabled'] = 'on';
    $design['preset'] = '';
    $settings['classicDesign'] = $design;
    // The search box colors of the legacy styles follow the design, as in the editor
    $sync = ['inputBg' => 'searchBackgroundColor', 'inputText' => 'searchFontColor', 'inputBorder' => 'searchBorderColor'];
    foreach ($sync as $token => $style) {
      if (isset($value[$token]) && !empty($settings['styles']['useCustomStyles'])) {
        $settings['styles'][$style] = $design[$token];
        $settings['styles']['customCss'] = $this->customCss($settings['styles']);
      }
    }
  }

  private function applyColors($value, array &$settings)
  {
    if (!is_array($value)) {
      throw new InvalidArgumentException('Give an object, e.g. {"header_background": "#1e3a8a", "header_text": "#ffffff"}.');
    }
    $styles = isset($settings['styles']) && is_array($settings['styles']) ? $settings['styles'] : [];
    if (empty($styles['useCustomStyles'])) {
      // Start from the look of the first free preset, so the parts not given still look right
      $base = SupsysticTables_Tables_ClassicDesign::presets();
      $styles = array_merge($base['paper']['styles'], $styles);
      unset($styles['headerFontFamily'], $styles['cellFontFamily']);
    }
    foreach ($value as $key => $v) {
      if (isset(self::COLOR_STYLES[$key])) {
        $v = is_scalar($v) ? trim((string) $v) : '';
        if (!preg_match('/^#[0-9a-f]{6}$/iD', $v)) {
          throw new InvalidArgumentException(sprintf('%s: give a color as #rrggbb.', $key));
        }
        $styles[self::COLOR_STYLES[$key]] = strtolower($v);
      } elseif (isset(self::SIZE_STYLES[$key])) {
        list($style, $min, $max) = self::SIZE_STYLES[$key];
        if (!is_numeric($v) || (int) $v < $min || (int) $v > $max) {
          throw new InvalidArgumentException(sprintf('%s: give a number from %d to %d.', $key, $min, $max));
        }
        $styles[$style] = (string) (int) $v;
      } elseif (isset(self::FONT_STYLES[$key])) {
        if (!$this->isPro()) {
          throw new InvalidArgumentException(sprintf('%s: fonts are available in Data Tables PRO (with an active licence).', $key));
        }
        $v = is_scalar($v) ? trim((string) $v) : '';
        if ($v !== '' && $v !== 'default' && !preg_match('/^[A-Za-z][A-Za-z0-9 ]{1,59}$/', $v)) {
          throw new InvalidArgumentException(sprintf('%s: give a font name, e.g. "Roboto", or "default".', $key));
        }
        $styles[self::FONT_STYLES[$key]] = $v === '' ? 'default' : $v;
      } else {
        throw new InvalidArgumentException(sprintf('Unknown key "%s". Known: %s.', $key, implode(', ', array_merge(array_keys(self::COLOR_STYLES), array_keys(self::SIZE_STYLES), array_keys(self::FONT_STYLES)))));
      }
    }
    $settings['styles'] = $styles;
  }

  private function applyFilters($value, array &$settings, array &$notes)
  {
    if ($value === null || $value === false) {
      $settings['searching']['columnFilters'] = '';
      return;
    }
    if (!is_array($value)) {
      throw new InvalidArgumentException('Give an object {show_active, narrow, columns: {"B": {type, …}}}.');
    }
    $current = $this->readFilters($settings);
    $columns = [];
    foreach ((array) $current['columns'] as $letter => $filter) {
      $columns[$this->columnIndex($letter)] = $filter;
    }
    if (isset($value['columns'])) {
      if (!is_array($value['columns'])) {
        throw new InvalidArgumentException('columns: give an object {"B": {type, …}}.');
      }
      foreach ($value['columns'] as $col => $filter) {
        $index = is_numeric($col) ? (int) $col - 1 : (preg_match('/^[A-Z]{1,3}$/i', (string) $col) ? $this->columnIndex(strtoupper($col)) : -1);
        if ($index < 0) {
          throw new InvalidArgumentException(sprintf('columns: "%s" is not a column; give letters (A, B, …).', $col));
        }
        if ($filter === null) {
          unset($columns[$index]);
          continue;
        }
        $columns[$index] = $this->filterValue($filter, (string) $col);
      }
    }
    $config = [
      'version' => 1,
      'showActive' => isset($value['show_active']) ? $this->boolValue($value['show_active']) : (bool) $current['show_active'],
      'narrow' => isset($value['narrow']) ? $this->boolValue($value['narrow']) : (bool) $current['narrow'],
      'columns' => [],
    ];
    ksort($columns);
    foreach ($columns as $index => $filter) {
      $config['columns'][(string) $index] = $this->storedFilter($filter);
    }
    if (!$config['columns'] && $config['showActive'] && !$config['narrow']) {
      $settings['searching']['columnFilters'] = '';
    } else {
      if (!$config['columns']) {
        $config['columns'] = new stdClass();
      }
      $settings['searching']['columnFilters'] = wp_json_encode($config);
    }
    if ($config['columns'] && empty($settings['searching']['columnSearch'])) {
      $settings['searching']['columnSearch'] = 'on';
      $settings['searching']['columnSearchPosition'] = isset($settings['searching']['columnSearchPosition']) && in_array($settings['searching']['columnSearchPosition'], ['top', 'bottom', 'panel'], true) ? $settings['searching']['columnSearchPosition'] : 'top';
      $notes[] = 'column_search is now ' . $settings['searching']['columnSearchPosition'] . ': column filters show there (set column_search to panel for a filter panel above the table).';
    }
  }

  /**
   * A filter in the API shape, checked.
   */
  private function filterValue($filter, $col)
  {
    if (!is_array($filter)) {
      throw new InvalidArgumentException(sprintf('columns.%s: give an object {type, …}.', $col));
    }
    $type = isset($filter['type']) ? (string) $filter['type'] : 'text';
    if (!isset(self::FILTER_KEYS[$type]) || $type === 'common') {
      throw new InvalidArgumentException(sprintf('columns.%s.type: give text, select, multiselect, pills, range, date or none.', $col));
    }
    $keys = array_merge(self::FILTER_KEYS['common'], self::FILTER_KEYS[$type]);
    $out = ['type' => $type];
    foreach ($filter as $key => $v) {
      if ($key === 'type') {
        continue;
      }
      if (!isset($keys[$key])) {
        throw new InvalidArgumentException(sprintf('columns.%s.%s: not a key of a %s filter (keys: %s).', $col, $key, $type, implode(', ', array_keys($keys))));
      }
      if (isset(self::FILTER_ENUMS[$key]) && !in_array((string) $v, self::FILTER_ENUMS[$key], true)) {
        throw new InvalidArgumentException(sprintf('columns.%s.%s: give %s.', $col, $key, implode(', ', self::FILTER_ENUMS[$key])));
      }
      if (in_array($key, self::FILTER_BOOLEANS, true)) {
        $v = $this->boolValue($v);
      } elseif (in_array($key, ['min', 'max', 'step', 'default_min', 'default_max'], true)) {
        if ($v !== '' && $v !== null && !is_numeric($v)) {
          throw new InvalidArgumentException(sprintf('columns.%s.%s: give a number.', $col, $key));
        }
        $v = $v === null ? '' : (string) $v;
      } elseif ($key === 'list') {
        $items = is_array($v) ? $v : explode("\n", (string) $v);
        $v = array_values(array_filter(array_map(function ($i) {
          return sanitize_text_field(is_scalar($i) ? (string) $i : '');
        }, $items), 'strlen'));
      } else {
        $v = sanitize_text_field(is_scalar($v) ? (string) $v : '');
      }
      $out[$key] = $v;
    }

    return $out;
  }

  /**
   * A filter as the editor stores it (tables.column-filters.editor.js): stored key names, the list one per line,
   * empty values left out.
   */
  private function storedFilter(array $filter)
  {
    $type = $filter['type'];
    $keys = array_merge(self::FILTER_KEYS['common'], isset(self::FILTER_KEYS[$type]) ? self::FILTER_KEYS[$type] : []);
    $out = ['type' => $type];
    foreach ($filter as $api => $v) {
      if ($api === 'type' || !isset($keys[$api])) {
        continue;
      }
      if ($api === 'list') {
        $v = implode("\n", (array) $v);
      }
      if ($v === '' || $v === [] || $v === null) {
        continue;
      }
      $out[$keys[$api]] = $v;
    }

    return $out;
  }

  /**
   * The CSS the editor compiles from the legacy styles (tables.view.js "Table Styling"), with the rules of the
   * layout and alignment fields when they are set.
   * @param array $styles
   * @return string
   */
  public function customCss(array $styles)
  {
    $builder = $this->environment->getModule('core')->getModelsFactory()->get('builder', 'wizard');
    $css = method_exists($builder, 'getCustomCss') && is_callable([$builder, 'getCustomCss']) ? $builder->getCustomCss($styles) : '';
    $table = '#supsystic-table-{id}';
    $wrapper = $table . '_wrapper';
    if (!empty($styles['fixedLayout'])) {
      $css .= $table . ', ' . $wrapper . ' .dataTables_scroll table { table-layout: fixed !important; overflow-wrap: break-word; }';
    }
    foreach (['verticalAlignment' => 'vertical-align', 'horizontalAlignment' => 'text-align'] as $key => $property) {
      if (!empty($styles[$key]) && preg_match('/^(top|middle|bottom|left|center|right)$/', $styles[$key])) {
        $css .= $table . ' th, ' . $table . ' td { ' . $property . ': ' . $styles[$key] . '; }';
      }
    }
    if (!empty($styles['paginationPosition']) && in_array($styles['paginationPosition'], ['left', 'center', 'right'], true)) {
      $css .= $wrapper . ' .dataTables_paginate { text-align: ' . $styles['paginationPosition'] . '; float: none; }';
    }

    return $css;
  }

  // -------------------------------------------------------------------------
  // Protected settings
  // -------------------------------------------------------------------------

  /**
   * The protected settings a write would change.
   * @param array $old
   * @param array $new
   * @return string[] Paths
   */
  public static function protectedChanges(array $old, array $new)
  {
    $changed = [];
    foreach (self::PROTECTED_PATHS as $path) {
      $a = self::pathValue($old, $path);
      $b = self::pathValue($new, $path);
      if (self::normalize($a) !== self::normalize($b)) {
        $changed[] = $path;
      }
    }

    return $changed;
  }

  /**
   * The new settings with the stored protected values put back (used when a full settings write drops them).
   */
  public static function keepProtected(array $new, array $old)
  {
    foreach (self::PROTECTED_PATHS as $path) {
      $value = self::pathValue($old, $path);
      $keys = explode('.', $path);
      $ref = &$new;
      $last = array_pop($keys);
      foreach ($keys as $key) {
        if (!isset($ref[$key]) || !is_array($ref[$key])) {
          $ref[$key] = [];
        }
        $ref = &$ref[$key];
      }
      if ($value === null) {
        unset($ref[$last]);
      } else {
        $ref[$last] = $value;
      }
      unset($ref);
    }

    return $new;
  }

  private static function pathValue(array $a, $path)
  {
    foreach (explode('.', $path) as $key) {
      if (!is_array($a) || !array_key_exists($key, $a)) {
        return null;
      }
      $a = $a[$key];
    }

    return $a;
  }

  /**
   * Values compared as the editor stores them: empty strings and arrays count as unset, scalars as strings.
   */
  private static function normalize($v)
  {
    if (is_array($v)) {
      $out = [];
      foreach ($v as $k => $item) {
        $n = self::normalize($item);
        if ($n !== null) {
          $out[(string) $k] = $n;
        }
      }
      ksort($out);
      return $out ? $out : null;
    }
    if ($v === null || $v === '' || $v === false) {
      return null;
    }

    return is_bool($v) ? '1' : (string) $v;
  }

  // -------------------------------------------------------------------------
  // Values
  // -------------------------------------------------------------------------

  private function get(array $a, $path)
  {
    return self::pathValue($a, $path);
  }

  private function set(array &$a, $path, $value)
  {
    $keys = explode('.', $path);
    $last = array_pop($keys);
    $ref = &$a;
    foreach ($keys as $key) {
      if (!isset($ref[$key]) || !is_array($ref[$key])) {
        $ref[$key] = [];
      }
      $ref = &$ref[$key];
    }
    $ref[$last] = $value;
  }

  private function remove(array &$a, $path)
  {
    $keys = explode('.', $path);
    $last = array_pop($keys);
    $ref = &$a;
    foreach ($keys as $key) {
      if (!isset($ref[$key]) || !is_array($ref[$key])) {
        return;
      }
      $ref = &$ref[$key];
    }
    unset($ref[$last]);
  }

  private function boolValue($value)
  {
    if (is_bool($value)) {
      return $value;
    }
    if (is_numeric($value)) {
      return (int) $value !== 0;
    }
    $v = strtolower(trim((string) $value));
    if (in_array($v, ['on', 'true', 'yes'], true)) {
      return true;
    }
    if (in_array($v, ['off', 'false', 'no', ''], true)) {
      return false;
    }
    throw new InvalidArgumentException('Give true or false.');
  }

  private function intValue(array $o, $value)
  {
    if (!is_numeric($value) || (int) $value != $value) {
      throw new InvalidArgumentException(sprintf('Give a whole number from %d to %d.', $o['min'], $o['max']));
    }
    $n = (int) $value;
    if ($n < $o['min'] || $n > $o['max']) {
      throw new InvalidArgumentException(sprintf('Give a whole number from %d to %d.', $o['min'], $o['max']));
    }

    return $n;
  }

  private function enumValue(array $o, $value)
  {
    $v = is_scalar($value) ? (string) $value : '';
    if (!in_array($v, $o['values'], true)) {
      throw new InvalidArgumentException('Give one of: ' . implode(', ', $o['values']) . '.');
    }

    return $v;
  }

  private function stringValue($value, $max)
  {
    if ($value !== null && !is_scalar($value)) {
      throw new InvalidArgumentException('Give a text.');
    }
    $value = (string) $value;
    if ((function_exists('mb_strlen') ? mb_strlen($value) : strlen($value)) > $max) {
      throw new InvalidArgumentException(sprintf('At most %d characters.', $max));
    }

    return $value;
  }

  private function formatValue($value, $pattern)
  {
    $text = trim($this->stringValue($value, 30));
    if ($text === '' || !preg_match($pattern, $text) || preg_match('/[<>"\'`\\\\]/', $text)) {
      throw new InvalidArgumentException('Give a format like the examples of get_options_map.');
    }

    return $text;
  }

  private function widthValue($value)
  {
    $text = strtolower(trim($this->stringValue($value, 10)));
    if ($text === 'auto') {
      return ['100', 'auto'];
    }
    if (preg_match('/^(\d{1,4})\s*(%|px)$/', $text, $m) && (int) $m[1] > 0 && ($m[2] === 'px' || (int) $m[1] <= 100)) {
      return [$m[1], $m[2]];
    }
    throw new InvalidArgumentException('Give "100%", "800px" or "auto".');
  }

  private function sanitizeHtml($text)
  {
    $model = $this->environment->getModule('core')->getModelsFactory()->get('tables');

    return method_exists($model, 'sanitizeString') ? (string) $model->sanitizeString($text) : wp_kses_post($text);
  }

  /**
   * @param int $index 0-based
   * @return string A, B, …, Z, AA, …
   */
  public function letters($index)
  {
    $s = '';
    for ($n = (int) $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
      $s = chr(65 + (($n - 1) % 26)) . $s;
    }

    return $s;
  }

  /**
   * @param string $letters A, B, …
   * @return int 0-based
   */
  public function columnIndex($letters)
  {
    $n = 0;
    foreach (str_split(strtoupper($letters)) as $c) {
      $n = $n * 26 + (ord($c) - 64);
    }

    return $n - 1;
  }
}

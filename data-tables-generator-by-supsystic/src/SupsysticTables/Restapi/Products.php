<?php

/**
 * Class SupsysticTables_Restapi_Products
 *
 * WooCommerce product tables for the REST API (MCP): the choices (columns, layouts, sources, tools, categories),
 * creating a table through the table wizard, and changing the product-table settings in the format the editor saves
 * (woo_settings['woocommerce'], run through the editor's own sanitizer). The products themselves are changed in
 * WooCommerce, never here.
 */
class SupsysticTables_Restapi_Products
{
  /** API name of a wizard tool => [wizard key, PRO] */
  const TOOLS = [
    'sorting' => ['ordering', false],
    'paging' => ['paging', false],
    'info' => ['info', false],
    'bulk_add_to_cart' => ['multi', false],
    'search' => ['searching', true],
    'category_filter' => ['filterCategory', true],
    'price_filter' => ['filterPrice', true],
    'column_picker' => ['columns', true],
  ];

  /** API name of a yes/no setting => [stored key, PRO] */
  const FLAGS = [
    'hide_out_of_stock' => ['hide_out_of_stock', false],
    'bulk_add_to_cart' => ['multiple_add_cart', false],
    'checkout_button' => ['view_checkout_show', false],
    'hide_view_cart_button' => ['view_cart_hide', false],
    'show_private' => ['show_private', true],
    'category_filter' => ['filter_category_list', true],
    'stock_filter' => ['filter_stock_status', true],
    'attribute_filter' => ['filter_attribute', true],
    'expand_filters' => ['expand_filter_row', true],
  ];

  const UPDATE_KEYS = [
    'columns', 'titles', 'hidden', 'column_options', 'product_ids', 'add_product_ids', 'remove_product_ids', 'exclude_product_ids',
    'categories', 'all_products', 'price_filter', 'thumbnail_size', 'thumbnail_width', 'thumbnail_height', 'palette',
    'hide_out_of_stock', 'bulk_add_to_cart', 'checkout_button', 'hide_view_cart_button', 'show_private', 'category_filter',
    'stock_filter', 'attribute_filter', 'expand_filters',
  ];

  const PRO_NOTE = 'is available in Data Tables PRO (with an active licence).';

  /** @var object */
  private $environment;

  /**
   * @param object $environment
   */
  public function __construct($environment)
  {
    $this->environment = $environment;
  }

  public function wooActive()
  {
    return class_exists('WooCommerce') && function_exists('wc_get_products') && (bool) $this->environment->getModule('woocommerce');
  }

  public function isPro()
  {
    return (bool) $this->environment->isPro();
  }

  private function factory()
  {
    return $this->environment->getModule('core')->getModelsFactory();
  }

  /**
   * @return array slug => ['id', 'slug', 'name', 'sub']
   */
  private function allColumns()
  {
    $out = [];
    foreach ((array) $this->factory()->get('Woocolumns', 'woocommerce')->getAllWooColumns() as $column) {
      $out[$column['slug']] = $column;
    }

    return $out;
  }

  /**
   * What a product table can be made of.
   * @return array
   */
  public function choices()
  {
    $columns = $this->allColumns();
    $byId = [];
    foreach ($columns as $column) {
      $byId[(string) $column['id']] = $column['slug'];
    }
    $catalog = $this->factory()->get('catalog', 'wizard');
    $layouts = [];
    foreach ($catalog->getWooLayouts() as $key => $layout) {
      $layouts[$key] = [
        'name' => $layout['name'],
        'text' => $layout['text'],
        'columns' => array_values(array_filter(array_map(function ($id) use ($byId) {
          return isset($byId[(string) $id]) ? $byId[(string) $id] : null;
        }, $layout['columns']))),
      ];
    }
    $tools = [];
    foreach (self::TOOLS as $name => $def) {
      $tools[$name] = ['pro' => $def[1]];
    }
    $categories = [];
    $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 300]);
    foreach (is_array($terms) ? $terms : [] as $term) {
      $categories[] = ['id' => (int) $term->term_id, 'slug' => $term->slug, 'name' => $term->name, 'count' => (int) $term->count];
    }
    $palettes = [];
    $module = $this->environment->getModule('woocommerce');
    foreach ($module && method_exists($module, 'getWooClassicPalettes') ? $module->getWooClassicPalettes() : [] as $key => $palette) {
      $palettes[$key] = ['name' => $palette['name'], 'tone' => $palette['tone'], 'pro' => !empty($palette['pro'])];
    }

    return [
      'pro_active' => $this->isPro(),
      'columns' => array_values(array_map(function ($c) {
        return ['slug' => $c['slug'], 'name' => $c['name'], 'attribute' => !empty($c['sub'])];
      }, $columns)),
      'layouts' => $layouts,
      'sources' => [
        'latest' => ['text' => 'The 20 newest products.', 'pro' => false],
        'later' => ['text' => 'No products yet: add them with product_ids.', 'pro' => false],
        'all' => ['text' => 'All products, new ones appear by themselves.', 'pro' => true],
        'category' => ['text' => 'The products of categories, new ones appear by themselves.', 'pro' => true],
      ],
      'tools' => $tools,
      'categories' => $categories,
      'palettes' => (object) $palettes,
      'note' => 'Products themselves (names, prices, stock, images) are changed in WooCommerce, not in the table.',
    ];
  }

  // -------------------------------------------------------------------------
  // Create
  // -------------------------------------------------------------------------

  /**
   * Creates a product table through the table wizard.
   * @param array $input title, layout, source, categories, tools, palette
   * @return array The wizard result (id, title, type, url, shortcode)
   */
  public function create(array $input)
  {
    foreach (array_keys($input) as $key) {
      if (!in_array($key, ['title', 'layout', 'source', 'categories', 'tools', 'palette'], true)) {
        throw new InvalidArgumentException(sprintf('Unknown field "%s". Known: title, layout, source, categories, tools, palette.', $key));
      }
    }
    $catalog = $this->factory()->get('catalog', 'wizard');
    $layouts = $catalog->getWooLayouts();
    $layout = isset($input['layout']) ? (string) $input['layout'] : 'catalog';
    if (!isset($layouts[$layout])) {
      throw new InvalidArgumentException('layout: give ' . implode(', ', array_keys($layouts)) . '.');
    }
    $source = isset($input['source']) ? (string) $input['source'] : 'latest';
    if (!in_array($source, ['latest', 'later', 'all', 'category'], true)) {
      throw new InvalidArgumentException('source: give latest, later, all or category.');
    }
    if (in_array($source, ['all', 'category'], true) && !$this->isPro()) {
      throw new InvalidArgumentException('source ' . $source . ' ' . self::PRO_NOTE . ' latest and later are free.');
    }
    $woo = ['layout' => $layout, 'source' => $source, 'tools' => []];
    if ($source === 'category') {
      $woo['categories'] = $this->categoryIds(isset($input['categories']) ? $input['categories'] : [], true);
    } elseif (!empty($input['categories'])) {
      throw new InvalidArgumentException('categories: only with source category.');
    }
    $tools = isset($input['tools']) ? $input['tools'] : [];
    if (!is_array($tools)) {
      throw new InvalidArgumentException('tools: give a list, e.g. ["sorting", "paging"].');
    }
    // A list of names, or {name: true}
    $names = array_keys($tools) === range(0, count($tools) - 1) ? $tools : array_keys(array_filter($tools));
    foreach ($names as $name) {
      $name = (string) $name;
      if (!isset(self::TOOLS[$name])) {
        throw new InvalidArgumentException('tools: give ' . implode(', ', array_keys(self::TOOLS)) . '.');
      }
      if (self::TOOLS[$name][1] && !$this->isPro()) {
        throw new InvalidArgumentException('tools ' . $name . ' ' . self::PRO_NOTE);
      }
      $woo['tools'][self::TOOLS[$name][0]] = true;
    }
    $answers = ['goal' => 'woo', 'woo' => $woo];
    if (isset($input['title'])) {
      $answers['title'] = (string) $input['title'];
    }
    if (isset($input['palette']) && $input['palette'] !== '' && $input['palette'] !== null) {
      $palettes = $this->environment->getModule('woocommerce')->getWooClassicPalettes();
      if (!isset($palettes[(string) $input['palette']])) {
        throw new InvalidArgumentException('palette: unknown. GET /product-columns lists the palettes.');
      }
      if (!empty($palettes[(string) $input['palette']]['pro']) && !$this->isPro()) {
        throw new InvalidArgumentException('palette ' . self::PRO_NOTE);
      }
      $answers['palette'] = (string) $input['palette'];
    }

    return $this->factory()->get('builder', 'wizard')->create($answers);
  }

  // -------------------------------------------------------------------------
  // Read
  // -------------------------------------------------------------------------

  /**
   * The product-table settings of a table in the API shape.
   * @param object $table
   * @return array
   */
  public function read($table)
  {
    $woo = $this->stored($table);
    $columns = [];
    foreach ($this->order($woo) as $column) {
      $title = !empty($column['show_display_name']) && isset($column['display_name']) && $column['display_name'] !== '' ? $column['display_name'] : '';
      foreach (['name', 'original_name'] as $key) {
        $title = $title !== '' ? $title : (isset($column[$key]) ? (string) $column[$key] : '');
      }
      $entry = ['slug' => $column['slug'], 'title' => $title !== '' ? $title : $column['slug'], 'hidden' => !empty($column['hide_column'])];
      $options = [];
      if (!empty($column['max_width'])) {
        $options['max_width'] = (int) $column['max_width'];
      }
      foreach (['text_align' => 'align', 'vertical_align' => 'valign'] as $key => $api) {
        if (!empty($column[$key])) {
          $options[$api] = $column[$key];
        }
      }
      if (!empty($column['hide_responsive'])) {
        $options['hide_on_mobile'] = true;
      }
      if (!empty($column['disable_sorting'])) {
        $options['sorting'] = false;
      }
      if (!empty($column['hide_search_input'])) {
        $options['search_input'] = false;
      }
      if (!empty($column['show_price_search_inputs'])) {
        $options['price_inputs'] = true;
      }
      if ($options) {
        $entry['options'] = $options;
      }
      $columns[] = $entry;
    }
    $list = function ($value) {
      return array_values(array_filter(array_map('absint', explode(',', (string) $value))));
    };
    $auto = !empty($woo['auto_categories_enable']);
    $categories = $auto ? array_map('trim', explode(',', isset($woo['auto_categories_list']) ? (string) $woo['auto_categories_list'] : '')) : [];
    $out = [
      'columns' => $columns,
      'product_ids' => $list(isset($woo['productids']) ? $woo['productids'] : ''),
      'exclude_product_ids' => $list(isset($woo['exclude_productids']) ? $woo['exclude_productids'] : ''),
      'all_products' => $auto && in_array('all', $categories, true),
      'categories' => $auto ? array_values(array_map('intval', array_filter($categories, 'is_numeric'))) : [],
      'price_filter' => !empty($woo['filter_price_show_inputs']) || !empty($woo['filter_price_show_slider']),
      'thumbnail_size' => isset($woo['thumbnail_size']) ? (string) $woo['thumbnail_size'] : 'thumbnail',
    ];
    foreach (self::FLAGS as $api => $def) {
      $out[$api] = !empty($woo[$def[0]]);
    }

    return $out;
  }

  // -------------------------------------------------------------------------
  // Update
  // -------------------------------------------------------------------------

  /**
   * Changes the product-table settings; all or nothing.
   * @param object $table
   * @param array $changes
   * @return array The settings after the change (API shape)
   */
  public function update($table, array $changes)
  {
    if (!$changes) {
      throw new InvalidArgumentException('Give the settings to change. GET /tables/{id}/product-table shows them.');
    }
    foreach (array_keys($changes) as $key) {
      if (!in_array($key, self::UPDATE_KEYS, true)) {
        if (preg_match('/price|stock|sku|sale|regular|description|image|weight|inventory|product_name|^name$/i', (string) $key) && $key !== 'price_filter') {
          throw new InvalidArgumentException(sprintf('"%s": products (names, prices, stock, images) are changed in WooCommerce, not in the table.', $key));
        }
        throw new InvalidArgumentException(sprintf('Unknown setting "%s". Known: %s.', $key, implode(', ', self::UPDATE_KEYS)));
      }
    }
    $before = $this->stored($table);
    $woo = $before;
    $touched = [];

    if (isset($changes['columns']) || isset($changes['titles']) || isset($changes['hidden']) || isset($changes['column_options'])) {
      $woo['order'] = $this->applyColumns($woo, $changes);
      $touched[] = 'order';
    }
    if (array_key_exists('product_ids', $changes)) {
      $woo['productids'] = implode(',', $this->productIds($changes['product_ids'], 'product_ids'));
      $touched[] = 'productids';
    }
    if (array_key_exists('add_product_ids', $changes) || array_key_exists('remove_product_ids', $changes)) {
      $ids = array_values(array_filter(array_map('absint', explode(',', isset($woo['productids']) ? (string) $woo['productids'] : ''))));
      if (array_key_exists('add_product_ids', $changes)) {
        $ids = array_values(array_unique(array_merge($ids, $this->productIds($changes['add_product_ids'], 'add_product_ids'))));
      }
      if (array_key_exists('remove_product_ids', $changes)) {
        $ids = array_values(array_diff($ids, array_map('absint', (array) $changes['remove_product_ids'])));
      }
      $woo['productids'] = implode(',', $ids);
      $touched[] = 'productids';
    }
    if (array_key_exists('exclude_product_ids', $changes)) {
      $this->requirePro('exclude_product_ids');
      $woo['exclude_productids'] = implode(',', $this->productIds($changes['exclude_product_ids'], 'exclude_product_ids'));
      $touched[] = 'exclude_productids';
    }
    if (array_key_exists('categories', $changes) || array_key_exists('all_products', $changes)) {
      $this->requirePro(array_key_exists('categories', $changes) ? 'categories' : 'all_products');
      if (!empty($changes['all_products'])) {
        $woo['auto_categories_enable'] = 'on';
        $woo['auto_categories_list'] = 'all';
      } else {
        $ids = array_key_exists('categories', $changes) ? $this->categoryIds($changes['categories'], false) : [];
        $woo['auto_categories_enable'] = $ids ? 'on' : '';
        $woo['auto_categories_list'] = implode(',', $ids);
      }
      $touched[] = 'auto_categories_enable';
      $touched[] = 'auto_categories_list';
    }
    foreach (self::FLAGS as $api => $def) {
      if (!array_key_exists($api, $changes)) {
        continue;
      }
      if ($def[1]) {
        $this->requirePro($api);
      }
      $woo[$def[0]] = $this->boolValue($changes[$api], $api) ? 'on' : '';
      $touched[] = $def[0];
    }
    if (array_key_exists('price_filter', $changes)) {
      $this->requirePro('price_filter');
      $on = $this->boolValue($changes['price_filter'], 'price_filter') ? 'on' : '';
      $woo['filter_price_show_inputs'] = $on;
      $woo['filter_price_show_slider'] = $on;
      $touched[] = 'filter_price_show_inputs';
      $touched[] = 'filter_price_show_slider';
    }
    if (array_key_exists('thumbnail_size', $changes)) {
      $sizes = $this->imageSizes();
      $size = (string) $changes['thumbnail_size'];
      if (!in_array($size, $sizes, true)) {
        throw new InvalidArgumentException('thumbnail_size: give ' . implode(', ', $sizes) . '.');
      }
      $woo['thumbnail_size'] = $size;
      $touched[] = 'thumbnail_size';
    }
    foreach (['thumbnail_width', 'thumbnail_height'] as $key) {
      if (!array_key_exists($key, $changes)) {
        continue;
      }
      $v = $changes[$key];
      if ($v !== null && $v !== '' && (!is_numeric($v) || (int) $v < 1 || (int) $v > 2000)) {
        throw new InvalidArgumentException($key . ': give px from 1 to 2000, or null.');
      }
      $woo[$key] = $v === null || $v === '' ? '' : (int) $v;
      $touched[] = $key;
    }
    if (array_key_exists('palette', $changes)) {
      $palettes = $this->environment->getModule('woocommerce')->getWooClassicPalettes();
      if (!isset($palettes[(string) $changes['palette']])) {
        throw new InvalidArgumentException('palette: unknown. GET /product-columns lists the palettes.');
      }
      if (!empty($palettes[(string) $changes['palette']]['pro'])) {
        $this->requirePro('palette');
      }
      $woo['design'] = $this->environment->getModule('woocommerce')->getWooPaletteDesign((string) $changes['palette']);
      $touched[] = 'design';
    }

    // The editor's sanitizer. The "_present" flags tell it the checkboxes were on the form, so the stored values are
    // kept rather than reset to "on".
    $woo['enable'] = 'on';
    // The sanitizer unslashes the order JSON and the texts, as they come from $_POST: slash them like WordPress
    // slashes a POST, or "Ц" (stored by wp_json_encode) and quotes would lose their backslashes
    if (isset($woo['order']) && is_string($woo['order'])) {
      $woo['order'] = wp_slash($woo['order']);
    }
    if (isset($woo['translations']) && is_array($woo['translations'])) {
      $woo['translations'] = wp_slash($woo['translations']);
    }
    $woo['_view_checkout_show_present'] = '1';
    $woo['_filter_price_show_inputs_present'] = '1';
    $woo['_filter_price_show_slider_present'] = '1';
    $clean = $this->environment->getModule('woocommerce')->getController()->sanitizeWizardSettings($woo);
    $clean = $clean['woocommerce'];

    // A free site resets PRO settings the table has (as the free editor does on save): refuse instead. With PRO the
    // sanitizer keeps them (it may only fill in defaults).
    $lost = [];
    foreach ($this->isPro() ? [] : $before as $key => $value) {
      if (in_array($key, $touched, true) || strpos($key, '_') === 0 || !array_key_exists($key, $clean)) {
        continue;
      }
      if ($this->normalize($key, $value) !== $this->normalize($key, $clean[$key]) && $this->normalize($key, $value) !== null) {
        $lost[] = $key;
      }
    }
    if ($lost) {
      throw new InvalidArgumentException('Saving here would reset settings of this table that need Data Tables PRO (' . implode(', ', $lost) . '). Change it in the table editor or activate PRO; nothing was changed.');
    }

    $model = $this->factory()->get('tables');
    $this->environment->getModule('tables')->setIniLimits();
    $model->set((int) $table->id, ['woo_settings' => serialize(['woocommerce' => $clean])]);

    $fresh = $model->getById((int) $table->id);

    return $this->read($fresh ? $fresh : $table);
  }

  /**
   * The column order (woocommerce.order JSON) with the changes.
   */
  private function applyColumns(array $woo, array $changes)
  {
    $all = $this->allColumns();
    $current = [];
    foreach ($this->order($woo) as $column) {
      $current[$column['slug']] = $column;
    }
    if (isset($changes['columns'])) {
      if (!is_array($changes['columns']) || !$changes['columns']) {
        throw new InvalidArgumentException('columns: give the column slugs in order, e.g. ["thumbnail", "product_title", "price", "add_to_cart"]. GET /product-columns lists them.');
      }
      $order = [];
      foreach ($changes['columns'] as $slug) {
        $slug = is_scalar($slug) ? sanitize_key((string) $slug) : '';
        if (!isset($all[$slug])) {
          throw new InvalidArgumentException(sprintf('columns: "%s" is not a product column. GET /product-columns lists them.', $slug));
        }
        if (isset($order[$slug])) {
          throw new InvalidArgumentException(sprintf('columns: "%s" is listed twice.', $slug));
        }
        // A column already in the table keeps its options; a new one gets its name as the title, as the wizard does
        $order[$slug] = isset($current[$slug]) ? $current[$slug] : [
          'id' => (string) $all[$slug]['id'],
          'slug' => $slug,
          'name' => $all[$slug]['name'],
          'original_name' => $all[$slug]['name'],
          'show_display_name' => 1,
          'display_name' => $all[$slug]['name'],
        ];
      }
    } else {
      $order = $current;
    }
    if (isset($changes['titles'])) {
      if (!is_array($changes['titles'])) {
        throw new InvalidArgumentException('titles: give {"slug": "Title"}.');
      }
      foreach ($changes['titles'] as $slug => $title) {
        if (!isset($order[$slug])) {
          throw new InvalidArgumentException(sprintf('titles: "%s" is not a column of the table.', $slug));
        }
        $title = $title === null ? '' : sanitize_text_field(is_scalar($title) ? (string) $title : '');
        $order[$slug]['show_display_name'] = $title !== '' ? 1 : 0;
        $order[$slug]['display_name'] = $title;
      }
    }
    if (isset($changes['hidden'])) {
      $this->requirePro('hidden');
      if (!is_array($changes['hidden'])) {
        throw new InvalidArgumentException('hidden: give the slugs of the columns to hide, [] for none.');
      }
      foreach ($changes['hidden'] as $slug) {
        if (!isset($order[$slug])) {
          throw new InvalidArgumentException(sprintf('hidden: "%s" is not a column of the table.', $slug));
        }
      }
      foreach ($order as $slug => $column) {
        $order[$slug]['hide_column'] = in_array($slug, $changes['hidden'], true) ? 1 : 0;
      }
    }
    if (isset($changes['column_options'])) {
      $this->requirePro('column_options');
      if (!is_array($changes['column_options'])) {
        throw new InvalidArgumentException('column_options: give {"slug": {max_width, align, valign, hide_on_mobile, sorting, search_input, price_inputs}}.');
      }
      foreach ($changes['column_options'] as $slug => $options) {
        if (!isset($order[$slug]) || !is_array($options)) {
          throw new InvalidArgumentException(sprintf('column_options: "%s" is not a column of the table.', $slug));
        }
        foreach ($options as $key => $v) {
          switch ($key) {
            case 'max_width':
              if ($v !== null && $v !== '' && (!is_numeric($v) || (int) $v < 1 || (int) $v > 2000)) {
                throw new InvalidArgumentException('column_options.max_width: give px from 1 to 2000, or null.');
              }
              $order[$slug]['max_width'] = $v === null || $v === '' ? '' : (int) $v;
              break;
            case 'align':
            case 'valign':
              $values = $key === 'align' ? ['left', 'center', 'right'] : ['top', 'middle', 'bottom'];
              if ($v !== null && $v !== '' && !in_array($v, $values, true)) {
                throw new InvalidArgumentException('column_options.' . $key . ': give ' . implode(', ', $values) . ', or null.');
              }
              $order[$slug][$key === 'align' ? 'text_align' : 'vertical_align'] = $v === null ? '' : (string) $v;
              break;
            case 'hide_on_mobile':
              $order[$slug]['hide_responsive'] = $this->boolValue($v, 'hide_on_mobile') ? 1 : 0;
              break;
            case 'sorting':
              $order[$slug]['disable_sorting'] = $this->boolValue($v, 'sorting') ? 0 : 1;
              break;
            case 'search_input':
              $order[$slug]['hide_search_input'] = $this->boolValue($v, 'search_input') ? 0 : 1;
              break;
            case 'price_inputs':
              $order[$slug]['show_price_search_inputs'] = $this->boolValue($v, 'price_inputs') ? 1 : 0;
              break;
            default:
              throw new InvalidArgumentException(sprintf('column_options.%s: give max_width, align, valign, hide_on_mobile, sorting, search_input or price_inputs.', $key));
          }
        }
      }
    }

    return wp_json_encode(array_values($order));
  }

  /**
   * The stored woocommerce settings of a product table.
   * @param object $table
   * @return array
   */
  private function stored($table)
  {
    $woo = isset($table->woo_settings) ? $table->woo_settings : [];
    if (is_string($woo)) {
      $woo = @unserialize($woo, ['allowed_classes' => false]);
    }
    $woo = is_array($woo) && isset($woo['woocommerce']) && is_array($woo['woocommerce']) ? $woo['woocommerce'] : [];

    return $woo;
  }

  /**
   * The column order; without one, the default columns the page shows.
   */
  private function order(array $woo)
  {
    $order = isset($woo['order']) ? $woo['order'] : '';
    $decoded = is_string($order) && $order !== '' ? json_decode($order, true) : (is_array($order) ? $order : null);
    if (is_array($decoded) && $decoded) {
      return array_values(array_filter($decoded, function ($c) {
        return is_array($c) && !empty($c['slug']);
      }));
    }
    $model = $this->factory()->get('wootables', 'woocommerce');

    return array_values((array) $model->getOrderColumns(false));
  }

  private function productIds($value, $key)
  {
    if (!is_array($value)) {
      $value = $value === null || $value === '' ? [] : explode(',', (string) $value);
    }
    $ids = [];
    foreach ($value as $id) {
      $id = absint($id);
      if (!$id || !in_array(get_post_type($id), ['product', 'product_variation'], true)) {
        throw new InvalidArgumentException(sprintf('%s: %s is not a WooCommerce product.', $key, is_scalar($id) ? $id : '?'));
      }
      $ids[] = $id;
    }
    if (count($ids) > 5000) {
      throw new InvalidArgumentException($key . ': at most 5000 products.');
    }

    return array_values(array_unique($ids));
  }

  /**
   * Category ids from ids or slugs.
   */
  private function categoryIds($value, $required)
  {
    $value = is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]);
    if (!$value && $required) {
      throw new InvalidArgumentException('categories: give category ids or slugs. GET /product-columns lists them.');
    }
    $ids = [];
    foreach ($value as $item) {
      $term = is_numeric($item) ? get_term((int) $item, 'product_cat') : get_term_by('slug', sanitize_title((string) $item), 'product_cat');
      if (!$term || is_wp_error($term)) {
        throw new InvalidArgumentException(sprintf('categories: "%s" is not a product category.', is_scalar($item) ? $item : '?'));
      }
      $ids[] = (int) $term->term_id;
    }

    return array_values(array_unique($ids));
  }

  private function imageSizes()
  {
    $module = $this->environment->getModule('woocommerce');
    $sizes = $module && method_exists($module, 'getImageSizes') ? (array) $module->getImageSizes() : [];
    $names = [];
    foreach ($sizes as $key => $size) {
      $names[] = is_string($key) ? $key : (is_array($size) && isset($size['value']) ? (string) $size['value'] : (string) $size);
    }
    $names = array_values(array_unique(array_filter($names, 'strlen')));

    return $names ? $names : array_values(array_merge(['thumbnail', 'medium', 'large', 'full'], get_intermediate_image_sizes()));
  }

  private function requirePro($what)
  {
    if (!$this->isPro()) {
      throw new InvalidArgumentException($what . ' ' . self::PRO_NOTE);
    }
  }

  private function boolValue($value, $key)
  {
    if (is_bool($value)) {
      return $value;
    }
    if ($value === 1 || $value === '1' || $value === 'true' || $value === 'on') {
      return true;
    }
    if ($value === 0 || $value === '0' || $value === 'false' || $value === '' || $value === null || $value === 'off') {
      return false;
    }
    throw new InvalidArgumentException($key . ': give true or false.');
  }

  /**
   * A stored value for comparing: JSON column orders decoded, empty values as null.
   */
  private function normalize($key, $value)
  {
    if ($key === 'order' && is_string($value)) {
      $value = json_decode($value, true);
    }
    if (is_array($value)) {
      $out = [];
      foreach ($value as $k => $v) {
        $n = $this->normalize('', $v);
        if ($n !== null) {
          $out[(string) $k] = $n;
        }
      }
      ksort($out);

      return $out ? $out : null;
    }
    if ($value === null || $value === '' || $value === false || $value === 0 || $value === '0') {
      return null;
    }

    return is_bool($value) ? '1' : (string) $value;
  }
}

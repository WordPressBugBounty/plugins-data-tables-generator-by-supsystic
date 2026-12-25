<?php

namespace Elementor;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * Elementor widget that inserts a Data Tables by Supsystic table, picked
 * from a dropdown, and previews it live in the editor.
 */
class Widget_Supsystic_Data_Tables extends Widget_Base
{
  public function get_name()
  {
    return 'supsystic_data_tables';
  }

  public function get_title()
  {
    // In the shared "Supsystic" panel category, so no "by Supsystic" (plugins/.claude/fix/shared/gutenberg-supsystic-category.md)
    return esc_html__('Data Tables', 'data-tables-generator-by-supsystic');
  }

  public function get_icon()
  {
    // The Supsystic icon, drawn by the CSS the module prints in the Elementor editor (plugins/.claude/fix/shared/builder-blocks-branding.md)
    return 'supsystic-el-icon';
  }

  public function get_categories()
  {
    return ['supsystic'];
  }

  public function get_keywords()
  {
    return ['table', 'data table', 'pricing table', 'supsystic'];
  }

  /**
   * The widget has no content_template(), so Elementor re-renders it via a
   * PHP round-trip on every settings change; this tells the editor to
   * reload the whole preview iframe for that round-trip instead of trying
   * to patch the DOM in place (same approach Elementor's own core Shortcode
   * widget uses).
   */
  public function is_reload_preview_required()
  {
    return true;
  }

  protected function register_controls()
  {
    $this->start_controls_section('section_supsystic_data_table', [
      'label' => esc_html__('Table', 'data-tables-generator-by-supsystic'),
    ]);

    $options = $this->getTableOptions();

    $this->add_control('table_id', [
      'label' => esc_html__('Select table', 'data-tables-generator-by-supsystic'),
      'type' => Controls_Manager::SELECT,
      'options' => $options ?: ['' => esc_html__('No tables yet - create one first', 'data-tables-generator-by-supsystic')],
      'default' => $options ? (string) array_key_first($options) : '',
    ]);

    // Edit / Create links like CES (plugins/.claude/fix/shared/builder-blocks-branding.md). The Edit link takes the
    // table picked above when it is clicked (script added by the module to the Elementor editor).
    if (current_user_can('manage_options')) {
      $base = admin_url('admin.php?page=supsystic-tables');
      $links = [
        '<a class="supsystic-tables-el-edit" href="' . esc_url($base) . '" data-base="' . esc_url($base . '&module=tables&action=view&id=') . '" target="_blank">' . esc_html__('Edit this table in Data Tables', 'data-tables-generator-by-supsystic') . '</a>',
        '<a href="' . esc_url($base . '#add') . '" target="_blank">' . esc_html__('Create a table in Data Tables', 'data-tables-generator-by-supsystic') . '</a>',
        '<a href="' . esc_url($base . '#add-woo') . '" target="_blank">' . esc_html__('Create a WooCommerce product table in Data Tables', 'data-tables-generator-by-supsystic') . '</a>',
        '<a href="' . esc_url($base . '#add-pricing') . '" target="_blank">' . esc_html__('Create a pricing table in Data Tables', 'data-tables-generator-by-supsystic') . '</a>',
      ];
      $this->add_control('supsystic_tables_links', [
        'type' => Controls_Manager::RAW_HTML,
        'raw' => implode('<br>', $links),
        'content_classes' => 'elementor-descriptor',
      ]);
    }

    $this->end_controls_section();
  }

  protected function render()
  {
    $settings = $this->get_settings_for_display();
    $tableId = !empty($settings['table_id']) ? (int) $settings['table_id'] : 0;

    if (!$tableId) {
      if (Plugin::$instance->editor->is_edit_mode()) {
        printf(
          '<div class="elementor-alert elementor-alert-info">%s</div>',
          esc_html__('Select a Data Table to display it here.', 'data-tables-generator-by-supsystic')
        );
      }
      return;
    }

    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- table markup is built/escaped by the plugin's own shortcode renderer.
    echo supsystic_tables_get($tableId);
  }

  /**
   * @return array id => label
   */
  private function getTableOptions()
  {
    $model = new \SupsysticTables_Tables_Model_Tables();
    $options = [];

    foreach ($model->getOptionsForSelect() as $id => $label) {
      $options[(string) $id] = $label;
    }

    return $options;
  }
}

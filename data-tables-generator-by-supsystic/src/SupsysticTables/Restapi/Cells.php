<?php

/**
 * Class SupsysticTables_Restapi_Cells
 *
 * Cell formatting and hidden rows/columns for the REST API, written in the format of the editor toolbar: classes in
 * the cell meta (bold, color-rrggbb, htCenter, …), formatType/format/type, and for hidden cells the class plus the
 * true/false field (hiddenCell / invisibleCell).
 */
class SupsysticTables_Restapi_Cells
{
  const FORMAT_KEYS = ['bold', 'italic', 'underline', 'color', 'background', 'font_size', 'font_family', 'align', 'valign', 'wrap', 'type', 'date_format', 'comment', 'cell_type', 'collapsible_row'];

  const TYPES = ['auto', 'text', 'number', 'currency', 'percent', 'date', 'time_duration'];

  /** @var object */
  private $environment;

  /**
   * @param object $environment
   */
  public function __construct($environment)
  {
    $this->environment = $environment;
  }

  private function model()
  {
    return $this->environment->getModule('core')->getModelsFactory()->get('tables');
  }

  /**
   * The rows of a table with their ids, in the order of the table.
   * @param int $tableId
   * @return array row id => row
   */
  private function rows($tableId)
  {
    $ids = $this->model()->getRowIds((int) $tableId);
    $byId = $this->model()->getRowsWithId((int) $tableId);
    $rows = [];
    foreach ($ids as $id) {
      if (isset($byId[$id]) && is_array($byId[$id])) {
        $rows[(int) $id] = $byId[$id];
      }
    }

    return $rows;
  }

  /**
   * A1 range → zero-based bounds. "B2:D10", "B2", "C:E" (whole columns), "3:5" (whole rows).
   * @param string $range
   * @param int $rowCount
   * @param int $colCount
   * @return array [r1, c1, r2, c2]
   */
  public function parseRange($range, $rowCount, $colCount)
  {
    $range = strtoupper(str_replace([' ', '$'], '', (string) $range));
    $parts = explode(':', $range);
    if (count($parts) === 1) {
      $parts[] = $parts[0];
    }
    if (count($parts) !== 2) {
      throw new InvalidArgumentException('Give the range in A1 notation: "B2:D10", "B2", "C:E" (columns) or "3:5" (rows).');
    }
    $points = [];
    foreach ($parts as $p) {
      if (!preg_match('/^([A-Z]{0,3})(\d{0,7})$/', $p, $m) || ($m[1] === '' && $m[2] === '')) {
        throw new InvalidArgumentException('Give the range in A1 notation: "B2:D10", "B2", "C:E" (columns) or "3:5" (rows).');
      }
      $points[] = [$m[2] === '' ? null : (int) $m[2] - 1, $m[1] === '' ? null : $this->columnIndex($m[1])];
    }
    $r1 = $points[0][0] === null ? 0 : $points[0][0];
    $r2 = $points[1][0] === null ? $rowCount - 1 : $points[1][0];
    $c1 = $points[0][1] === null ? 0 : $points[0][1];
    $c2 = $points[1][1] === null ? $colCount - 1 : $points[1][1];
    if ($r1 > $r2) {
      list($r1, $r2) = [$r2, $r1];
    }
    if ($c1 > $c2) {
      list($c1, $c2) = [$c2, $c1];
    }
    if ($r1 < 0 || $c1 < 0 || $r1 >= $rowCount || $c1 >= $colCount) {
      throw new InvalidArgumentException(sprintf('The range is outside the table (%d rows, %d columns: A1:%s%d).', $rowCount, $colCount, $this->letters($colCount - 1), $rowCount));
    }

    return [$r1, $c1, min($r2, $rowCount - 1), min($c2, $colCount - 1)];
  }

  /**
   * Formats the cells of a range.
   * @param int $tableId
   * @param string $range
   * @param array $format
   * @param array $settings Table settings (currency/percent/date formats)
   * @param bool $isPro
   * @return array ['cells' => count, 'range' => A1]
   */
  public function format($tableId, $range, array $format, array $settings, $isPro)
  {
    foreach (array_keys($format) as $key) {
      if (!in_array($key, self::FORMAT_KEYS, true)) {
        throw new InvalidArgumentException(sprintf('Unknown format "%s". Known: %s.', $key, implode(', ', self::FORMAT_KEYS)));
      }
    }
    foreach (['font_family', 'cell_type', 'collapsible_row'] as $proKey) {
      if (array_key_exists($proKey, $format) && !$isPro) {
        throw new InvalidArgumentException($proKey . ' is available in Data Tables PRO (with an active licence).');
      }
    }
    list($cellType, $rowType) = $this->proTypes($format);
    $edit = $this->formatEditor(array_diff_key($format, ['cell_type' => 1, 'collapsible_row' => 1]), $settings);
    $rows = $this->rows($tableId);
    list($r1, $c1, $r2, $c2) = $this->parseRange($range, count($rows), $this->colCount($rows));
    $changed = [];
    $count = 0;
    $index = 0;
    $assets = [];
    foreach ($rows as $rowId => $row) {
      if ($index >= $r1 && $index <= $r2) {
        for ($c = $c1; $c <= $c2; $c++) {
          if (!isset($row['cells'][$c]) || !is_array($row['cells'][$c])) {
            continue;
          }
          $row['cells'][$c] = $edit($row['cells'][$c]);
          if ($cellType !== null) {
            // As the toolbar: one of collapsibleCell / tooltipCell, or neither
            $row['cells'][$c]['meta'] = $this->swapClasses($row['cells'][$c], ['collapsibleCell', 'tooltipCell'], $cellType === 'collapsible' ? ['collapsibleCell'] : ($cellType === 'tooltip' ? ['tooltipCell'] : []));
          }
          $count++;
        }
        if ($rowType !== null) {
          // A collapsible row is a property of the whole row (every cell carries the class)
          $add = $rowType === 'none' ? [] : ($rowType === 'closed' ? ['collapsibleRow', 'collapsibleRowClosed'] : ['collapsibleRow']);
          foreach ((isset($row['cells']) && is_array($row['cells']) ? $row['cells'] : []) as $c => $cell) {
            $row['cells'][$c]['meta'] = $this->swapClasses(is_array($cell) ? $cell : [], ['collapsibleRow', 'collapsibleRowClosed', 'collapsibleCell'], $add);
          }
        }
        $changed[$rowId] = $row;
      }
      $index++;
    }
    if ($changed) {
      $this->model()->updateRowsByIds((int) $tableId, $changed);
    }
    if ($cellType === 'collapsible') {
      $assets[] = 'collapsibleCell';
    } elseif ($cellType === 'tooltip') {
      $assets[] = 'tooltipCell';
    }
    if ($rowType !== null && $rowType !== 'none') {
      $assets[] = 'collapsibleRow';
    }
    $this->requireAssets($tableId, $assets);

    $result = ['cells' => $count, 'range' => $this->letters($c1) . ($r1 + 1) . ':' . $this->letters($c2) . ($r2 + 1)];
    if ((($rowType !== null && $rowType !== 'none') || $cellType === 'collapsible') && !empty($settings['features']['paging'])) {
      $result['note'] = 'Collapsible rows work only without paging: turn paging off with update_table_options.';
    }

    return $result;
  }

  /**
   * The PRO cell types of a format: cell_type normal|collapsible|tooltip, collapsible_row open|closed|none. The
   * types for editing on the site (editable, file, select, date) are the site owner's.
   * @param array $format
   * @return array [cell type or null, row type or null]
   */
  private function proTypes(array $format)
  {
    $cellType = null;
    $rowType = null;
    if (array_key_exists('cell_type', $format)) {
      $cellType = $format['cell_type'] === null ? 'normal' : (string) $format['cell_type'];
      if (in_array(strtolower($cellType), ['editable', 'edit', 'file', 'editfile', 'select', 'selectable', 'dropdown', 'date', 'datefield', 'datepicker'], true)) {
        throw new InvalidArgumentException('cell_type: cells that visitors edit on the site (editable, file, select, date) are set by the site owner in the table editor; the API does not change them.');
      }
      if (!in_array($cellType, ['normal', 'collapsible', 'tooltip'], true)) {
        throw new InvalidArgumentException('cell_type: give normal, collapsible (a run of rows with such cells folds under its first row, which gets a + button) or tooltip (the text shows on an info icon).');
      }
    }
    if (array_key_exists('collapsible_row', $format)) {
      $rowType = $format['collapsible_row'] === null ? 'none' : (string) $format['collapsible_row'];
      if (!in_array($rowType, ['open', 'closed', 'none'], true)) {
        throw new InvalidArgumentException('collapsible_row: give open, closed or none.');
      }
    }

    return [$cellType, $rowType];
  }

  /**
   * The cell's classes with the given ones removed and the new ones added.
   */
  private function swapClasses(array $cell, array $remove, array $add)
  {
    $meta = isset($cell['meta']) && is_array($cell['meta']) ? array_values($cell['meta']) : [];

    return array_values(array_unique(array_merge(array_values(array_diff($meta, $remove)), $add)));
  }

  /**
   * A function that applies the format to a cell.
   */
  private function formatEditor(array $format, array $settings)
  {
    $classes = [];
    foreach (['bold', 'italic', 'underline'] as $flag) {
      if (array_key_exists($flag, $format)) {
        $classes[$flag] = $this->boolValue($format[$flag], $flag) ? [$flag] : [];
      }
    }
    foreach (['color' => 'color-', 'background' => 'bg-'] as $key => $prefix) {
      if (array_key_exists($key, $format)) {
        $v = $format[$key];
        if ($v === null || $v === '') {
          $classes[$prefix] = [];
        } elseif (is_string($v) && preg_match('/^#?([0-9a-f]{6})$/iD', trim($v), $m)) {
          $hex = strtolower($m[1]);
          // The editor removes the background class for white
          $classes[$prefix] = $key === 'background' && $hex === 'ffffff' ? [] : [$prefix . $hex];
        } else {
          throw new InvalidArgumentException(sprintf('%s: give a color as #rrggbb, or null to remove it.', $key));
        }
      }
    }
    if (array_key_exists('font_size', $format)) {
      $v = $format['font_size'];
      if ($v === null || $v === '' || $v === 'default') {
        $classes['fsize-'] = [];
      } elseif (is_numeric($v) && (int) $v >= 6 && (int) $v <= 100) {
        $classes['fsize-'] = ['fsize-' . (int) $v];
      } else {
        throw new InvalidArgumentException('font_size: give a number from 6 to 100, or null.');
      }
    }
    if (array_key_exists('font_family', $format)) {
      $v = $format['font_family'];
      if ($v === null || $v === '' || $v === 'default') {
        $classes['ffamily-'] = [];
      } elseif (is_string($v) && preg_match('/^[A-Za-z][A-Za-z ]{1,59}$/', trim($v))) {
        $classes['ffamily-'] = ['ffamily-' . str_replace(' ', '_', trim($v))];
      } else {
        throw new InvalidArgumentException('font_family: give a font name of letters and spaces, e.g. "Open Sans", or null.');
      }
    }
    $groups = [
      'align' => ['left' => 'htLeft', 'center' => 'htCenter', 'right' => 'htRight', 'justify' => 'htJustify'],
      'valign' => ['top' => 'htTop', 'middle' => 'htMiddle', 'bottom' => 'htBottom'],
      'wrap' => ['wrap' => null, 'overflow' => 'ww-v', 'clip' => 'ww-h'],
    ];
    $groupClasses = [];
    foreach ($groups as $key => $values) {
      if (!array_key_exists($key, $format)) {
        continue;
      }
      $v = $format[$key];
      if ($v === null || $v === '') {
        $groupClasses[$key] = [array_filter(array_values($values)), []];
        continue;
      }
      if (!is_string($v) || !array_key_exists($v, $values)) {
        throw new InvalidArgumentException(sprintf('%s: give %s, or null.', $key, implode(', ', array_keys($values))));
      }
      $groupClasses[$key] = [array_filter(array_values($values)), $values[$v] === null ? [] : [$values[$v]]];
    }
    $type = null;
    if (array_key_exists('type', $format)) {
      $type = $format['type'] === null ? 'auto' : (string) $format['type'];
      if (!in_array($type, self::TYPES, true)) {
        throw new InvalidArgumentException('type: give ' . implode(', ', self::TYPES) . '.');
      }
    }
    $dateFormat = null;
    if (array_key_exists('date_format', $format)) {
      $dateFormat = trim((string) $format['date_format']);
      if ($dateFormat === '' || !preg_match('/[DMYHhms]/', $dateFormat) || preg_match('/[<>"\'`\\\\]/', $dateFormat) || strlen($dateFormat) > 30) {
        throw new InvalidArgumentException('date_format: give a moment.js format, e.g. "DD.MM.YYYY" or "MMM D, YYYY".');
      }
      if ($type === null) {
        $type = 'date';
      }
    }
    $comment = null;
    $hasComment = array_key_exists('comment', $format);
    if ($hasComment && $format['comment'] !== null) {
      $comment = (string) $format['comment'];
      if (strlen($comment) > 1000) {
        throw new InvalidArgumentException('comment: at most 1000 characters.');
      }
    }
    $formats = [
      'currency' => isset($settings['currencyFormat']) && $settings['currencyFormat'] !== '' ? (string) $settings['currencyFormat'] : '$1,000.00',
      'percent' => isset($settings['percentFormat']) && $settings['percentFormat'] !== '' ? (string) $settings['percentFormat'] : '10.00%',
      'date' => $dateFormat !== null ? $dateFormat : (isset($settings['dateFormat']) && $settings['dateFormat'] !== '' ? (string) $settings['dateFormat'] : 'DD.MM.YYYY'),
      'time_duration' => isset($settings['timeDurationFormat']) && $settings['timeDurationFormat'] !== '' ? (string) $settings['timeDurationFormat'] : 'HH:mm',
    ];

    return function (array $cell) use ($classes, $groupClasses, $type, $formats, $hasComment, $comment) {
      $meta = isset($cell['meta']) && is_array($cell['meta']) ? array_values($cell['meta']) : [];
      // The editor's runtime class: its formats are stored as the real classes, it is never stored itself
      $meta = array_values(array_filter($meta, function ($c) {
        return $c !== 'formatedCell';
      }));
      foreach ($classes as $kind => $add) {
        $meta = array_values(array_filter($meta, function ($c) use ($kind) {
          $c = (string) $c;
          return in_array($kind, ['bold', 'italic', 'underline'], true) ? $c !== $kind : strpos($c, $kind) !== 0;
        }));
        $meta = array_merge($meta, $add);
      }
      foreach ($groupClasses as $pair) {
        list($remove, $add) = $pair;
        $meta = array_merge(array_values(array_diff($meta, $remove)), $add);
      }
      $cell['meta'] = array_values(array_unique($meta));
      if ($type !== null) {
        if ($type === 'auto') {
          $cell['formatType'] = '';
          $cell['format'] = '';
          $cell['type'] = 'text';
        } else {
          $cell['formatType'] = $type;
          $cell['type'] = $type === 'date' ? 'date' : 'text';
          $cell['format'] = isset($formats[$type]) ? $formats[$type] : '';
          if ($type === 'date') {
            $time = strtotime(isset($cell['data']) ? strip_tags((string) $cell['data']) : '');
            if ($time !== false) {
              // Milliseconds, as the editor stores the date for sorting
              $cell['dateOrder'] = $time * 1000;
            }
          }
        }
        if (!isset($cell['baseType']) || $cell['baseType'] === '') {
          $cell['baseType'] = 'text';
        }
      }
      if ($hasComment) {
        if ($comment === null || $comment === '') {
          unset($cell['comment']);
        } else {
          $cell['comment'] = ['value' => $comment];
        }
      }

      return $cell;
    };
  }

  /**
   * Hides or shows whole rows and columns, as the editor's "Hidden" / "Invisible" buttons do.
   * @param int $tableId
   * @param int[] $rows 1-based row numbers
   * @param string[] $columns column letters
   * @param string $mode hidden (left out of the page) | invisible (on the page but not shown, searchable) | visible
   * @return array ['rows' => [...], 'columns' => [...], 'mode' => ...]
   */
  public function visibility($tableId, array $rows, array $columns, $mode)
  {
    if (!in_array($mode, ['hidden', 'invisible', 'visible'], true)) {
      throw new InvalidArgumentException('mode: give hidden, invisible or visible.');
    }
    if (!$rows && !$columns) {
      throw new InvalidArgumentException('Give rows (numbers, row 1 = the first row) or columns (letters).');
    }
    $all = $this->rows($tableId);
    $rowCount = count($all);
    $colCount = $this->colCount($all);
    $rowIndexes = [];
    foreach ($rows as $r) {
      if (!is_numeric($r) || (int) $r < 1 || (int) $r > $rowCount) {
        throw new InvalidArgumentException(sprintf('rows: "%s" is not a row of the table (1 to %d).', is_scalar($r) ? $r : '?', $rowCount));
      }
      $rowIndexes[(int) $r - 1] = true;
    }
    $colIndexes = [];
    foreach ($columns as $c) {
      $c = strtoupper(trim(is_scalar($c) ? (string) $c : ''));
      $i = preg_match('/^[A-Z]{1,3}$/', $c) ? $this->columnIndex($c) : -1;
      if ($i < 0 || $i >= $colCount) {
        throw new InvalidArgumentException(sprintf('columns: "%s" is not a column of the table (A to %s).', $c, $this->letters($colCount - 1)));
      }
      $colIndexes[$i] = true;
    }
    $changed = [];
    $index = 0;
    foreach ($all as $rowId => $row) {
      $wholeRow = isset($rowIndexes[$index]);
      $touched = false;
      foreach ((isset($row['cells']) && is_array($row['cells']) ? $row['cells'] : []) as $c => $cell) {
        if (!$wholeRow && !isset($colIndexes[$c])) {
          continue;
        }
        $row['cells'][$c] = $this->setVisibility(is_array($cell) ? $cell : [], $mode);
        $touched = true;
      }
      if ($touched) {
        $changed[$rowId] = $row;
      }
      $index++;
    }
    if ($changed) {
      $this->model()->updateRowsByIds((int) $tableId, $changed);
    }

    return [
      'rows' => array_map(function ($i) {
        return $i + 1;
      }, array_keys($rowIndexes)),
      'columns' => array_map([$this, 'letters'], array_keys($colIndexes)),
      'mode' => $mode,
    ];
  }

  private function setVisibility(array $cell, $mode)
  {
    $meta = isset($cell['meta']) && is_array($cell['meta']) ? array_values($cell['meta']) : [];
    $meta = array_values(array_diff($meta, ['hiddenCell', 'invisibleCell']));
    if ($mode === 'hidden') {
      $meta[] = 'hiddenCell';
    } elseif ($mode === 'invisible') {
      $meta[] = 'invisibleCell';
    }
    $cell['meta'] = $meta;
    $cell['hiddenCell'] = $mode === 'hidden';
    $cell['invisibleCell'] = $mode === 'invisible';

    return $cell;
  }

  /**
   * Hidden rows and columns of a table. A row (column) is hidden when all its cells are hidden; invisible when none
   * of its cells is shown and at least one is invisible (a hidden column crossing an invisible row stays hidden).
   * @param int $tableId
   * @return array
   */
  public function hiddenSummary($tableId)
  {
    $all = $this->rows($tableId);
    $colCount = $this->colCount($all);
    $out = ['hidden_rows' => [], 'invisible_rows' => [], 'hidden_columns' => [], 'invisible_columns' => []];
    if (!$all || !$colCount) {
      return $out;
    }
    $grid = [];
    foreach (array_values($all) as $r => $row) {
      $cells = isset($row['cells']) && is_array($row['cells']) ? $row['cells'] : [];
      for ($c = 0; $c < $colCount; $c++) {
        $cell = isset($cells[$c]) && is_array($cells[$c]) ? $cells[$c] : [];
        $meta = isset($cell['meta']) && is_array($cell['meta']) ? $cell['meta'] : [];
        $grid[$r][$c] = !empty($cell['hiddenCell']) ? 'h' : (!empty($cell['invisibleCell']) || in_array('invisibleCell', $meta, true) ? 'i' : 'v');
      }
    }
    $state = function (array $line) {
      if (in_array('v', $line, true)) {
        return '';
      }

      return in_array('i', $line, true) ? 'invisible' : 'hidden';
    };
    foreach ($grid as $r => $line) {
      if (($s = $state($line)) !== '') {
        $out[$s . '_rows'][] = $r + 1;
      }
    }
    for ($c = 0; $c < $colCount; $c++) {
      if (($s = $state(array_column($grid, $c))) !== '') {
        $out[$s . '_columns'][] = $this->letters($c);
      }
    }

    return $out;
  }

  /**
   * Merges the cells of a range, or unmerges the merged areas a range touches, as the editor does: meta.mergedCells
   * (0-based {row, col, rowspan, colspan}) plus hidden = true on every cell of the area.
   * @param int $tableId
   * @param string $range
   * @param bool $merge
   * @return array ['merged' => [A1 ranges of the table], 'note' => ...]
   */
  public function merge($tableId, $range, $merge)
  {
    $model = $this->model();
    $rows = $this->rows($tableId);
    list($r1, $c1, $r2, $c2) = $this->parseRange($range, count($rows), $this->colCount($rows));
    $meta = $model->getMeta((int) $tableId);
    $meta = is_array($meta) ? $meta : [];
    $areas = isset($meta['mergedCells']) && is_array($meta['mergedCells']) ? array_values(array_filter($meta['mergedCells'], 'is_array')) : [];
    $touch = function (array $a) use ($r1, $c1, $r2, $c2) {
      $ar2 = (int) $a['row'] + max(1, (int) $a['rowspan']) - 1;
      $ac2 = (int) $a['col'] + max(1, (int) $a['colspan']) - 1;

      return !($ar2 < $r1 || (int) $a['row'] > $r2 || $ac2 < $c1 || (int) $a['col'] > $c2);
    };
    $flags = []; // [row][col] => hidden flag to write
    if ($merge) {
      if ($r1 === $r2 && $c1 === $c2) {
        throw new InvalidArgumentException('Give a range of two or more cells, e.g. "A1:C1".');
      }
      foreach ($areas as $a) {
        if ($touch($a)) {
          throw new InvalidArgumentException(sprintf('The range overlaps the merged cells %s: unmerge them first.', $this->areaRange($a)));
        }
      }
      $areas[] = ['row' => $r1, 'col' => $c1, 'rowspan' => $r2 - $r1 + 1, 'colspan' => $c2 - $c1 + 1];
      for ($r = $r1; $r <= $r2; $r++) {
        for ($c = $c1; $c <= $c2; $c++) {
          $flags[$r][$c] = true;
        }
      }
    } else {
      $kept = [];
      foreach ($areas as $a) {
        if (!$touch($a)) {
          $kept[] = $a;
          continue;
        }
        for ($r = (int) $a['row']; $r < (int) $a['row'] + max(1, (int) $a['rowspan']); $r++) {
          for ($c = (int) $a['col']; $c < (int) $a['col'] + max(1, (int) $a['colspan']); $c++) {
            $flags[$r][$c] = false;
          }
        }
      }
      if (count($kept) === count($areas)) {
        throw new InvalidArgumentException('No merged cells in this range.');
      }
      $areas = $kept;
    }
    $changed = [];
    $index = 0;
    foreach ($rows as $rowId => $row) {
      if (isset($flags[$index])) {
        foreach ($flags[$index] as $c => $hidden) {
          if (isset($row['cells'][$c]) && is_array($row['cells'][$c])) {
            $row['cells'][$c]['hidden'] = $hidden;
          }
        }
        $changed[$rowId] = $row;
      }
      $index++;
    }
    if ($changed) {
      $model->updateRowsByIds((int) $tableId, $changed);
    }
    $meta['mergedCells'] = array_values($areas);
    $model->setMeta((int) $tableId, $meta);

    return [
      'merged' => array_map([$this, 'areaRange'], $meta['mergedCells']),
      'note' => $meta['mergedCells'] ? 'A table with merged cells can not be sorted by visitors: sorting is off on the page while cells are merged.' : '',
    ];
  }

  /**
   * Column widths (meta.columnsFixedWidth: "120px", "20%", "auto") and row heights (row "height" in px).
   * @param int $tableId
   * @param array $columns letter => width or null
   * @param array $rowHeights row number (1 = first) => px or null
   * @return array ['column_widths', 'row_heights']
   */
  public function sizes($tableId, array $columns, array $rowHeights)
  {
    $model = $this->model();
    $rows = $this->rows($tableId);
    $rowCount = count($rows);
    $colCount = $this->colCount($rows);
    $meta = $model->getMeta((int) $tableId);
    $meta = is_array($meta) ? $meta : [];
    if ($columns) {
      $fixed = isset($meta['columnsFixedWidth']) && is_array($meta['columnsFixedWidth']) ? $meta['columnsFixedWidth'] : [];
      foreach ($columns as $letter => $width) {
        $letter = strtoupper(trim((string) $letter));
        $c = preg_match('/^[A-Z]{1,3}$/', $letter) ? $this->columnIndex($letter) : -1;
        if ($c < 0 || $c >= $colCount) {
          throw new InvalidArgumentException(sprintf('columns: "%s" is not a column of the table (A to %s).', $letter, $this->letters($colCount - 1)));
        }
        if ($width === null || $width === '') {
          $fixed[$c] = '';
          continue;
        }
        $w = strtolower(trim(is_scalar($width) ? (string) $width : ''));
        if (is_numeric($w)) {
          $w .= 'px';
        }
        if ($w !== 'auto' && (!preg_match('/^(\d{1,4})(px|%)$/', $w, $m) || (int) $m[1] < 1 || ($m[2] === '%' && (int) $m[1] > 100))) {
          throw new InvalidArgumentException(sprintf('columns.%s: give "120px", "20%%", "auto" or null.', $letter));
        }
        $fixed[$c] = $w;
      }
      $list = [];
      $max = $fixed ? max(array_keys($fixed)) : -1;
      for ($c = 0; $c <= $max; $c++) {
        $list[] = isset($fixed[$c]) && is_string($fixed[$c]) ? $fixed[$c] : '';
      }
      $meta['columnsFixedWidth'] = $list;
      $model->setMeta((int) $tableId, $meta);
    }
    if ($rowHeights) {
      $changed = [];
      $byIndex = array_keys($rows);
      foreach ($rowHeights as $number => $height) {
        if (!is_numeric($number) || (int) $number < 1 || (int) $number > $rowCount) {
          throw new InvalidArgumentException(sprintf('rows: "%s" is not a row of the table (1 to %d).', $number, $rowCount));
        }
        if ($height !== null && $height !== '' && (!is_numeric($height) || (int) $height < 10 || (int) $height > 2000)) {
          throw new InvalidArgumentException(sprintf('rows.%s: give a height in px from 10 to 2000, or null.', $number));
        }
        $rowId = $byIndex[(int) $number - 1];
        $row = isset($changed[$rowId]) ? $changed[$rowId] : $rows[$rowId];
        if ($height === null || $height === '') {
          unset($row['height']);
        } else {
          $row['height'] = (int) $height;
        }
        $changed[$rowId] = $row;
      }
      $model->updateRowsByIds((int) $tableId, $changed);
    }

    return $this->layoutSummary($tableId);
  }

  /**
   * Merged areas, column widths and row heights of a table.
   * @param int $tableId
   * @return array
   */
  public function layoutSummary($tableId)
  {
    $meta = $this->model()->getMeta((int) $tableId);
    $meta = is_array($meta) ? $meta : [];
    $widths = [];
    foreach (isset($meta['columnsFixedWidth']) && is_array($meta['columnsFixedWidth']) ? $meta['columnsFixedWidth'] : [] as $c => $w) {
      if (is_string($w) && $w !== '') {
        $widths[$this->letters((int) $c)] = $w;
      }
    }
    $heights = [];
    $index = 0;
    foreach ($this->rows($tableId) as $row) {
      $index++;
      if (!empty($row['height'])) {
        $heights[(string) $index] = (int) $row['height'];
      }
    }
    $merged = isset($meta['mergedCells']) && is_array($meta['mergedCells']) ? array_values(array_filter($meta['mergedCells'], 'is_array')) : [];

    return [
      'merged_cells' => array_map([$this, 'areaRange'], $merged),
      'column_widths' => $widths ? $widths : (object) [],
      'row_heights' => $heights ? $heights : (object) [],
    ];
  }

  /**
   * @param array $a {row, col, rowspan, colspan}
   * @return string A1 range
   */
  public function areaRange(array $a)
  {
    $r = (int) $a['row'];
    $c = (int) $a['col'];

    return $this->letters($c) . ($r + 1) . ':' . $this->letters($c + max(1, (int) $a['colspan']) - 1) . ($r + max(1, (int) $a['rowspan']));
  }

  /**
   * Adds the names of the PRO cell types a table now uses to meta.requiredAssets, so the page loads their scripts
   * (PRO Tables/Module::loadTableAssets reads the list when it is not empty).
   * @param int $tableId
   * @param string[] $assets
   */
  public function requireAssets($tableId, array $assets)
  {
    if (!$assets) {
      return;
    }
    $model = $this->model();
    $meta = $model->getMeta((int) $tableId);
    $meta = is_array($meta) ? $meta : [];
    $required = isset($meta['requiredAssets']) && is_array($meta['requiredAssets']) ? $meta['requiredAssets'] : [];
    $before = $required;
    foreach ($assets as $asset) {
      $required[$asset] = true;
    }
    if ($required !== $before) {
      $meta['requiredAssets'] = $required;
      $model->setMeta((int) $tableId, $meta);
    }
  }

  private function colCount(array $rows)
  {
    $n = 0;
    foreach ($rows as $row) {
      $n = max($n, isset($row['cells']) && is_array($row['cells']) ? count($row['cells']) : 0);
    }

    return $n;
  }

  private function boolValue($value, $key)
  {
    if (is_bool($value)) {
      return $value;
    }
    if ($value === null || $value === 0 || $value === '0' || $value === 'false' || $value === '') {
      return false;
    }
    if ($value === 1 || $value === '1' || $value === 'true') {
      return true;
    }
    throw new InvalidArgumentException(sprintf('%s: give true or false.', $key));
  }

  /**
   * @param int $index 0-based
   * @return string
   */
  public function letters($index)
  {
    $s = '';
    for ($n = (int) $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
      $s = chr(65 + (($n - 1) % 26)) . $s;
    }

    return $s;
  }

  private function columnIndex($letters)
  {
    $n = 0;
    foreach (str_split(strtoupper($letters)) as $c) {
      $n = $n * 26 + (ord($c) - 64);
    }

    return $n - 1;
  }
}

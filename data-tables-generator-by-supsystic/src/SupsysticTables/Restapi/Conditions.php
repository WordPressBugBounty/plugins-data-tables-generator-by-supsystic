<?php

/**
 * Class SupsysticTables_Restapi_Conditions
 *
 * Conditional formatting (PRO) for the REST API, stored as the editor's dialog stores it (PRO model "conditions"):
 * {range: "A1:B5", condition: {conditionType: cellIs|containsText, operatorType, text, condition: [values],
 * style: {bold: "on", italic: "on", underline: "on", bg_color: "rrggbb", color: "rrggbb"}}}.
 */
class SupsysticTables_Restapi_Conditions
{
  /** API name => [stored operator, condition type, number of values] */
  const OPERATORS = [
    'equal' => ['equal', 'cellIs', 1],
    'not_equal' => ['notEqual', 'cellIs', 1],
    'greater_than' => ['greaterThan', 'cellIs', 1],
    'greater_or_equal' => ['greaterThanOrEqual', 'cellIs', 1],
    'less_than' => ['lessThan', 'cellIs', 1],
    'less_or_equal' => ['lessThanOrEqual', 'cellIs', 1],
    'between' => ['between', 'cellIs', 2],
    'contains' => ['containsText', 'containsText', 1],
    'not_contains' => ['notContains', 'containsText', 1],
    'begins_with' => ['beginsWith', 'containsText', 1],
    'ends_with' => ['endsWith', 'containsText', 1],
  ];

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
   * @return object|null The PRO model, or null without PRO
   */
  private function model()
  {
    if (!$this->environment->isPro()) {
      return null;
    }
    try {
      return $this->environment->getModule('core')->getModelsFactory()->get('conditions', 'tables');
    } catch (Throwable $e) {
      return null;
    }
  }

  public function available()
  {
    return $this->model() !== null;
  }

  /**
   * The rules of a table in the API shape, numbered from 1.
   * @param int $tableId
   * @return array
   */
  public function rules($tableId)
  {
    $model = $this->model();
    if (!$model) {
      throw new InvalidArgumentException('Conditional formatting is available in Data Tables PRO (with an active licence).');
    }
    $out = [];
    foreach ((array) $model->getConditions((int) $tableId) as $i => $rule) {
      $out[] = ['number' => $i + 1] + $this->toApi($rule);
    }

    return $out;
  }

  /**
   * Adds a rule (after the others).
   * @param int $tableId
   * @param array $rule API shape
   * @return array The rules
   */
  public function add($tableId, array $rule)
  {
    $model = $this->model();
    if (!$model) {
      throw new InvalidArgumentException('Conditional formatting is available in Data Tables PRO (with an active licence).');
    }
    $stored = (array) $model->getConditions((int) $tableId);
    if (count($stored) >= 100) {
      throw new InvalidArgumentException('A table can have at most 100 rules.');
    }
    $stored[] = $this->toStored($rule);
    $model->setConditions((int) $tableId, $stored);

    return $this->rules($tableId);
  }

  /**
   * Deletes rule N (1-based), or all rules when $number is 0.
   * @param int $tableId
   * @param int $number
   * @return array The rules left
   */
  public function delete($tableId, $number)
  {
    $model = $this->model();
    if (!$model) {
      throw new InvalidArgumentException('Conditional formatting is available in Data Tables PRO (with an active licence).');
    }
    $stored = array_values((array) $model->getConditions((int) $tableId));
    if ($number > 0) {
      if (!isset($stored[$number - 1])) {
        throw new InvalidArgumentException(sprintf('There is no rule %d (the table has %d).', $number, count($stored)));
      }
      array_splice($stored, $number - 1, 1);
    } else {
      $stored = [];
    }
    $model->setConditions((int) $tableId, $stored);

    return $this->rules($tableId);
  }

  private function toApi(array $rule)
  {
    $c = isset($rule['condition']) && is_array($rule['condition']) ? $rule['condition'] : [];
    $when = '';
    foreach (self::OPERATORS as $api => $def) {
      if (isset($c['operatorType']) && $c['operatorType'] === $def[0]) {
        $when = $api;
      }
    }
    $values = isset($c['condition']) && is_array($c['condition']) ? array_values($c['condition']) : [];
    $style = isset($c['style']) && is_array($c['style']) ? $c['style'] : [];
    $out = [
      'range' => isset($rule['range']) ? (string) $rule['range'] : '',
      'when' => $when !== '' ? $when : (isset($c['operatorType']) ? (string) $c['operatorType'] : ''),
      'values' => $values,
      'style' => array_filter([
        'bold' => !empty($style['bold']) && $style['bold'] === 'on',
        'italic' => !empty($style['italic']) && $style['italic'] === 'on',
        'underline' => !empty($style['underline']) && $style['underline'] === 'on',
        'background' => !empty($style['bg_color']) ? '#' . ltrim((string) $style['bg_color'], '#') : null,
        'color' => !empty($style['color']) ? '#' . ltrim((string) $style['color'], '#') : null,
      ], function ($v) {
        return $v !== null && $v !== false;
      }),
    ];

    return $out;
  }

  /**
   * A rule of the API → the stored shape, checked.
   */
  private function toStored(array $rule)
  {
    $range = strtoupper(str_replace([' ', '$'], '', isset($rule['range']) && is_scalar($rule['range']) ? (string) $rule['range'] : ''));
    if (!preg_match('/^[A-Z]{1,3}\d{1,7}(:[A-Z]{1,3}\d{1,7})?$/', $range)) {
      throw new InvalidArgumentException('range: give cells in A1 notation, e.g. "C2:C100".');
    }
    if (strpos($range, ':') === false) {
      $range .= ':' . $range;
    }
    $when = isset($rule['when']) && is_scalar($rule['when']) ? (string) $rule['when'] : '';
    if (!isset(self::OPERATORS[$when])) {
      throw new InvalidArgumentException('when: give ' . implode(', ', array_keys(self::OPERATORS)) . '.');
    }
    list($operator, $type, $count) = self::OPERATORS[$when];
    $values = isset($rule['values']) ? $rule['values'] : (isset($rule['value']) ? [$rule['value']] : []);
    $values = is_array($values) ? array_values($values) : [$values];
    if (count($values) !== $count) {
      throw new InvalidArgumentException($count === 2 ? 'values: give two values for between, e.g. [10, 20].' : 'value: give one value (a number, a text or a cell like "B1").');
    }
    foreach ($values as $i => $v) {
      if (!is_scalar($v) || (string) $v === '') {
        throw new InvalidArgumentException('values: give numbers, texts or cells like "B1".');
      }
      $v = sanitize_text_field((string) $v);
      if (strlen($v) > 200) {
        throw new InvalidArgumentException('values: at most 200 characters.');
      }
      if ($type === 'cellIs' && !is_numeric($v) && !preg_match('/^[A-Z]{1,3}\d{1,7}$/i', $v) && in_array($when, ['greater_than', 'greater_or_equal', 'less_than', 'less_or_equal', 'between'], true)) {
        throw new InvalidArgumentException(sprintf('values: "%s" is not a number or a cell; %s compares numbers.', $v, $when));
      }
      $values[$i] = $v;
    }
    $style = isset($rule['style']) && is_array($rule['style']) ? $rule['style'] : [];
    $stored = [];
    foreach (['bold', 'italic', 'underline'] as $flag) {
      if (!empty($style[$flag]) && $style[$flag] !== 'false') {
        $stored[$flag] = 'on';
      }
    }
    foreach (['background' => 'bg_color', 'color' => 'color'] as $api => $key) {
      if (!isset($style[$api]) || $style[$api] === null || $style[$api] === '') {
        continue;
      }
      if (!is_string($style[$api]) || !preg_match('/^#?([0-9a-f]{6})$/iD', trim($style[$api]), $m)) {
        throw new InvalidArgumentException(sprintf('style.%s: give a color as #rrggbb.', $api));
      }
      $stored[$key] = strtolower($m[1]);
    }
    if (!$stored) {
      throw new InvalidArgumentException('style: give at least one of bold, italic, underline, background, color.');
    }

    return [
      'range' => $range,
      'condition' => [
        'conditionType' => $type,
        'operatorType' => $operator,
        'text' => $type === 'containsText' ? $values[0] : null,
        'condition' => $values,
        'style' => $stored,
      ],
    ];
  }
}

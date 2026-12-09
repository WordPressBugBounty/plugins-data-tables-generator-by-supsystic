<?php

/**
 * Class SupsysticTables_Restapi_PricingEdit
 *
 * Creates and edits pricing tables for the REST API. The plans live in the pricing builder's HTML (meta.pricingBuilder:
 * html, and with the monthly/yearly switcher one HTML per option in toggleVariants). Edits change the cards in every
 * HTML in place, so the design made in the pricing editor stays; new plans are copies of an existing card. Saved
 * through the builder model, which filters the HTML like the editor's save.
 */
class SupsysticTables_Restapi_PricingEdit
{
  const PLAN_KEYS = ['name', 'description', 'price', 'period', 'price_yearly', 'period_yearly', 'features', 'button_text', 'button_url', 'badge', 'highlighted'];

  /** @var object */
  private $environment;

  /**
   * @param object $environment
   */
  public function __construct($environment)
  {
    $this->environment = $environment;
  }

  private function factory()
  {
    return $this->environment->getModule('core')->getModelsFactory();
  }

  private function module()
  {
    return $this->environment->getModule('pricing');
  }

  /**
   * Themes this site can use: key => [label, pro].
   * @return array
   */
  public function templates()
  {
    $module = $this->module();
    $active = $module->getTemplates();
    $all = method_exists($module, 'getPremiumTemplates') ? array_merge($active, $module->getPremiumTemplates()) : $active;
    $out = [];
    foreach ($all as $key => $t) {
      $out[$key] = ['name' => isset($t['label']) ? (string) $t['label'] : $key, 'pro' => !isset($active[$key]) || !empty($t['premium'])];
      if (isset($active[$key])) {
        $out[$key]['available'] = true;
      }
    }

    return $out;
  }

  private function capabilities()
  {
    $caps = $this->module()->getCapabilities();

    return is_array($caps) ? $caps : [];
  }

  /**
   * Creates a pricing table with the wizard, then puts the given plans in.
   * @param array $data title, template, plans, badge, hover_animation, billing
   * @return int Table id
   */
  public function create(array $data)
  {
    $plans = isset($data['plans']) && is_array($data['plans']) ? array_values($data['plans']) : [];
    if (count($plans) < 1 || count($plans) > 8) {
      throw new InvalidArgumentException('plans: give 1 to 8 plans, e.g. [{"name": "Basic", "price": "$9", "period": "/ month", "features": ["…"], "button_text": "Buy", "button_url": "https://…"}].');
    }
    $template = isset($data['template']) && $data['template'] !== '' ? (string) $data['template'] : 'classic';
    $this->checkTemplate($template);
    $billing = !empty($data['billing']);
    if (!$billing) {
      foreach ($plans as $plan) {
        if (is_array($plan) && (isset($plan['price_yearly']) || isset($plan['period_yearly']))) {
          $billing = true;
        }
      }
    }
    if ($billing && empty($this->capabilities()['toggle'])) {
      throw new InvalidArgumentException('The monthly/yearly switcher is available in Data Tables PRO (with an active licence).');
    }
    foreach ($plans as $i => $plan) {
      $plan = is_array($plan) ? $plan : [];
      $this->checkPlan($plan, 'plans.' . ($i + 1), true);
      if ($billing && (!isset($plan['price_yearly']) || $plan['price_yearly'] === '')) {
        throw new InvalidArgumentException(sprintf('plans.%d.price_yearly: with the monthly/yearly switcher every plan needs its yearly price.', $i + 1));
      }
      $plans[$i] = $plan;
    }
    $title = isset($data['title']) ? trim(sanitize_text_field((string) $data['title'])) : '';
    $result = $this->factory()->get('builder', 'wizard')->create([
      'goal' => 'pricing',
      'title' => $title !== '' ? $title : 'Pricing',
      'pricing' => [
        'set' => 'saas',
        'count' => max(2, min(4, count($plans))),
        'template' => $template,
        'extras' => ['badge' => true, 'billing' => $billing, 'hover' => !empty($data['hover_animation'])],
      ],
    ]);
    $id = (int) (is_array($result) && isset($result['id']) ? $result['id'] : (is_array($result) && isset($result['table']['id']) ? $result['table']['id'] : 0));
    if (!$id) {
      throw new RuntimeException('The pricing table could not be created.');
    }
    // The wizard made 2–4 sample plans: make it exactly the given plans
    $this->edit($id, function (array &$docs) use ($plans) {
      $count = $this->cardCount($docs);
      while ($count < count($plans)) {
        $this->addCard($docs, $count, $count);
        $count++;
      }
      while ($count > count($plans)) {
        $this->removeCard($docs, $count);
        $count--;
      }
      foreach ($plans as $i => $plan) {
        // Nothing of the wizard's sample plans stays: what a plan does not give is empty
        $this->applyPlan($docs, $i + 1, (array) $plan + $this->emptyPlan());
      }
    });

    return $id;
  }

  /**
   * Changes plan N (1-based).
   */
  public function updatePlan($id, $number, array $changes)
  {
    $this->checkPlan($changes, 'changes', false);
    $this->edit($id, function (array &$docs) use ($number, $changes) {
      $this->checkNumber($docs, $number);
      $this->applyPlan($docs, $number, $changes);
    });
  }

  /**
   * Adds a plan at a position (1-based; 0 or past the end = last), as a copy of a neighbouring card.
   */
  public function addPlan($id, array $plan, $position)
  {
    $this->checkPlan($plan, 'plan', true);
    $this->edit($id, function (array &$docs) use ($plan, $position) {
      $count = $this->cardCount($docs);
      if ($count >= 8) {
        throw new InvalidArgumentException('A pricing table has at most 8 plans here.');
      }
      $at = $position >= 1 && $position <= $count ? $position - 1 : $count;
      $this->addCard($docs, max(0, min($count - 1, $at > 0 ? $at - 1 : 0)), $at);
      // The copy keeps the card's design, not its texts: what the plan does not give is empty
      $this->applyPlan($docs, $at + 1, $plan + $this->emptyPlan());
    });
  }

  /**
   * A plan with every text empty, for the keys a new plan does not give.
   */
  private function emptyPlan()
  {
    return ['description' => null, 'price' => '', 'period' => '', 'features' => [], 'badge' => null, 'highlighted' => false, 'button_url' => '#'];
  }

  /**
   * Deletes plan N.
   */
  public function deletePlan($id, $number)
  {
    $this->edit($id, function (array &$docs) use ($number) {
      $this->checkNumber($docs, $number);
      if ($this->cardCount($docs) <= 1) {
        throw new InvalidArgumentException('A pricing table keeps at least one plan.');
      }
      $this->removeCard($docs, $number);
    });
  }

  /**
   * Table-level changes: template, hover_animation, billing (switcher on/off, labels, default option).
   */
  public function updateTable($id, array $data)
  {
    $known = ['template', 'hover_animation', 'billing', 'billing_labels', 'billing_default', 'max_width'];
    foreach (array_keys($data) as $key) {
      if (!in_array($key, $known, true)) {
        throw new InvalidArgumentException(sprintf('Unknown setting "%s". Known: %s.', $key, implode(', ', $known)));
      }
    }
    if (isset($data['template'])) {
      $this->checkTemplate((string) $data['template']);
    }
    if (!empty($data['billing']) && empty($this->capabilities()['toggle'])) {
      throw new InvalidArgumentException('The monthly/yearly switcher is available in Data Tables PRO (with an active licence).');
    }
    $this->edit($id, function (array &$docs, array &$builder) use ($data) {
      if (isset($data['template'])) {
        $old = (string) $builder['template'];
        $new = (string) $data['template'];
        foreach ($docs as $doc) {
          foreach ($this->xpath($doc)->query('//*[' . $this->has('st-pricing-grid') . ']') as $grid) {
            $classes = array_filter(preg_split('/\s+/', $grid->getAttribute('class')), function ($c) use ($old) {
              return $c !== '' && $c !== 'st-pricing-' . $old;
            });
            $classes[] = 'st-pricing-' . $new;
            $grid->setAttribute('class', implode(' ', array_unique($classes)));
          }
        }
        $builder['template'] = $new;
      }
      if (array_key_exists('hover_animation', $data)) {
        $builder['hoverAnimation'] = (bool) $data['hover_animation'];
      }
      if (isset($data['max_width'])) {
        $w = strtolower(trim((string) $data['max_width']));
        if (!preg_match('/^(\d{2,4})(px|%)$/', $w, $m) || ($m[2] === '%' && (int) $m[1] > 100)) {
          throw new InvalidArgumentException('max_width: give "100%" or "1100px".');
        }
        $builder['maxWidth'] = (int) $m[1];
        $builder['maxWidthUnit'] = $m[2];
      }
      if (array_key_exists('billing', $data)) {
        if ($data['billing']) {
          if (empty($builder['toggle']) || !isset($docs['variant:yearly'])) {
            // The yearly option starts as a copy: set its prices with price_yearly
            $builder['toggle'] = true;
            $docs['variant:monthly'] = $this->cloneDoc($docs['html']);
            $docs['variant:yearly'] = $this->cloneDoc($docs['html']);
            $builder['toggleOptions'] = [['key' => 'monthly', 'label' => 'Monthly'], ['key' => 'yearly', 'label' => 'Yearly']];
            $builder['toggleDefault'] = 'monthly';
          }
        } else {
          $builder['toggle'] = false;
          $builder['toggleOptions'] = [];
          $builder['toggleVariants'] = [];
          foreach (array_keys($docs) as $key) {
            if (strpos($key, 'variant:') === 0) {
              unset($docs[$key]);
            }
          }
        }
      }
      if (isset($data['billing_labels']) && is_array($data['billing_labels']) && !empty($builder['toggle'])) {
        foreach ($builder['toggleOptions'] as &$option) {
          if (isset($data['billing_labels'][$option['key']])) {
            $option['label'] = sanitize_text_field((string) $data['billing_labels'][$option['key']]);
          }
        }
        unset($option);
      }
      if (isset($data['billing_default']) && !empty($builder['toggle'])) {
        $default = (string) $data['billing_default'];
        if (!in_array($default, array_column($builder['toggleOptions'], 'key'), true)) {
          throw new InvalidArgumentException('billing_default: give monthly or yearly.');
        }
        $builder['toggleDefault'] = $default;
      }
    });
  }

  // -------------------------------------------------------------------------
  // Documents
  // -------------------------------------------------------------------------

  /**
   * Loads the builder of a pricing table, lets $fn change the HTML documents (and the builder), saves.
   * Documents: 'html' (always) and 'variant:<option>' for the switcher options.
   */
  private function edit($id, callable $fn)
  {
    $tables = $this->factory()->get('tables');
    $table = $tables->getById((int) $id);
    if (!$table || !isset($table->table_type) || $table->table_type !== 'pricing_table') {
      throw new InvalidArgumentException('This is not a pricing table.');
    }
    $model = $this->factory()->get('builder', 'pricing');
    $builder = $model->getBuilder($table);
    $docs = ['html' => $this->load((string) $builder['html'])];
    foreach ((array) $builder['toggleVariants'] as $key => $variantHtml) {
      $docs['variant:' . $key] = $this->load((string) $variantHtml);
    }
    $fn($docs, $builder);
    $builder['html'] = $this->save($docs['html']);
    $variants = [];
    foreach ($docs as $key => $doc) {
      if (strpos($key, 'variant:') === 0) {
        $variants[substr($key, 8)] = $this->save($doc);
      }
    }
    $builder['toggleVariants'] = $variants;
    // With the switcher the main HTML is the default option, as the wizard saves it
    if (!empty($builder['toggle']) && isset($variants[$builder['toggleDefault']])) {
      $builder['html'] = $variants[$builder['toggleDefault']];
    }
    $model->saveBuilder($tables->getById((int) $id), $builder, $this->capabilities(), $this->module()->getTemplates());
  }

  private function load($html)
  {
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="st-api-root">' . $html . '</div></body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return $doc;
  }

  private function save(DOMDocument $doc)
  {
    $root = $doc->getElementById('st-api-root');
    if (!$root) {
      $root = $this->xpath($doc)->query('//div[@id="st-api-root"]')->item(0);
    }
    $html = '';
    foreach ($root ? $root->childNodes : [] as $child) {
      $html .= $doc->saveHTML($child);
    }

    return $html;
  }

  private function cloneDoc(DOMDocument $doc)
  {
    return $this->load($this->save($doc));
  }

  private function xpath(DOMDocument $doc)
  {
    return new DOMXPath($doc);
  }

  private function has($class)
  {
    return 'contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")';
  }

  private function cards(DOMDocument $doc)
  {
    $out = [];
    foreach ($this->xpath($doc)->query('//article[' . $this->has('st-pricing-card') . ']') as $card) {
      $out[] = $card;
    }

    return $out;
  }

  private function cardCount(array $docs)
  {
    return count($this->cards($docs['html']));
  }

  private function checkNumber(array $docs, $number)
  {
    $count = $this->cardCount($docs);
    if ($number < 1 || $number > $count) {
      throw new InvalidArgumentException(sprintf('There is no plan %d: the table has %d plans (read them with get_pricing_table).', $number, $count));
    }
  }

  /**
   * Copies card $from (0-based) to place $at (0-based) in every document.
   */
  private function addCard(array &$docs, $from, $at)
  {
    foreach ($docs as $doc) {
      $cards = $this->cards($doc);
      if (!$cards) {
        throw new InvalidArgumentException('The pricing table has no plan card to copy: add one in the pricing editor.');
      }
      $source = $cards[min($from, count($cards) - 1)];
      $copy = $source->cloneNode(true);
      if ($at >= count($cards)) {
        $last = $cards[count($cards) - 1];
        $last->parentNode->insertBefore($copy, $last->nextSibling);
      } else {
        $cards[$at]->parentNode->insertBefore($copy, $cards[$at]);
      }
    }
  }

  private function removeCard(array &$docs, $number)
  {
    foreach ($docs as $doc) {
      $cards = $this->cards($doc);
      if (isset($cards[$number - 1])) {
        $cards[$number - 1]->parentNode->removeChild($cards[$number - 1]);
      }
    }
  }

  /**
   * Writes plan values into card N of every document. Prices: price/period go to the main HTML and every option
   * except yearly; price_yearly/period_yearly to the yearly option (and to data-price-yearly attributes).
   */
  private function applyPlan(array &$docs, $number, array $plan)
  {
    foreach ($docs as $key => $doc) {
      $cards = $this->cards($doc);
      if (!isset($cards[$number - 1])) {
        continue;
      }
      $card = $cards[$number - 1];
      $isYearly = $key === 'variant:yearly';
      $xpath = $this->xpath($doc);
      $first = function ($query) use ($xpath, $card) {
        $list = $xpath->query($query, $card);
        return $list && $list->length ? $list->item(0) : null;
      };
      $header = $first('.//*[' . $this->has('st-pricing-header') . ']');
      if (array_key_exists('name', $plan)) {
        $node = $header ? $first('.//*[' . $this->has('st-pricing-header') . ']//h3|.//*[' . $this->has('st-pricing-header') . ']//h2|.//*[' . $this->has('st-pricing-header') . ']//h4') : null;
        if (!$node && $header) {
          $node = $header->insertBefore($doc->createElement('h3'), $header->firstChild);
        }
        $this->setText($node, $plan['name']);
      }
      if (array_key_exists('description', $plan) && $header) {
        $node = $first('.//*[' . $this->has('st-pricing-header') . ']//p');
        if ($plan['description'] === null || $plan['description'] === '') {
          if ($node) {
            $node->parentNode->removeChild($node);
          }
        } else {
          if (!$node) {
            $node = $header->appendChild($doc->createElement('p'));
          }
          $this->setText($node, $plan['description']);
        }
      }
      $priceBox = $first('.//*[' . $this->has('st-pricing-price') . ']');
      if ($priceBox) {
        $strong = $xpath->query('.//strong', $priceBox)->item(0);
        $small = $xpath->query('.//small', $priceBox)->item(0);
        $price = $isYearly ? (array_key_exists('price_yearly', $plan) ? $plan['price_yearly'] : null) : (array_key_exists('price', $plan) ? $plan['price'] : null);
        $period = $isYearly ? (array_key_exists('period_yearly', $plan) ? $plan['period_yearly'] : null) : (array_key_exists('period', $plan) ? $plan['period'] : null);
        if ($price !== null) {
          if (!$strong) {
            $strong = $priceBox->insertBefore($doc->createElement('strong'), $priceBox->firstChild);
          }
          $this->setText($strong, $price);
        }
        if ($period !== null) {
          if (!$small) {
            $small = $priceBox->appendChild($doc->createElement('small'));
          }
          $this->setText($small, $period);
        }
        // Tables that keep both prices in attributes (data-price-monthly/yearly)
        foreach ([$strong, $small, $priceBox] as $node) {
          if (!$node) {
            continue;
          }
          foreach (['price' => ['price', 'price_yearly'], 'period' => ['period', 'period_yearly']] as $kind => $keys) {
            if ($node->hasAttribute('data-' . $kind . '-monthly') && array_key_exists($keys[0], $plan)) {
              $node->setAttribute('data-' . $kind . '-monthly', (string) $plan[$keys[0]]);
            }
            if ($node->hasAttribute('data-' . $kind . '-yearly') && array_key_exists($keys[1], $plan)) {
              $node->setAttribute('data-' . $kind . '-yearly', (string) $plan[$keys[1]]);
            }
          }
        }
      }
      if (array_key_exists('features', $plan)) {
        $list = $first('.//ul[' . $this->has('st-pricing-features') . ']') ?: $first('.//ul');
        if (!$list) {
          $list = $doc->createElement('ul');
          $list->setAttribute('class', 'st-pricing-features');
          $footer = $first('.//*[' . $this->has('st-pricing-footer') . ']');
          $footer ? $card->insertBefore($list, $footer) : $card->appendChild($list);
        }
        $model = $xpath->query('.//li', $list)->item(0);
        $model = $model ? $model->cloneNode(true) : null;
        while ($list->firstChild) {
          $list->removeChild($list->firstChild);
        }
        foreach ((array) $plan['features'] as $feature) {
          if ($model) {
            $li = $model->cloneNode(true);
            $textNode = $xpath->query('.//*[' . $this->has('st-pricing-feature-text') . ']', $li)->item(0);
            $this->setText($textNode ?: $li, $feature);
          } else {
            $li = $doc->createElement('li');
            $li->setAttribute('class', 'st-pricing-feature');
            $this->setText($li, $feature);
          }
          $list->appendChild($li);
        }
      }
      if (array_key_exists('button_text', $plan) || array_key_exists('button_url', $plan)) {
        $button = $first('.//*[' . $this->has('st-pricing-button') . ']') ?: $first('.//*[' . $this->has('st-pricing-footer') . ']//a');
        if (!$button) {
          $footer = $first('.//*[' . $this->has('st-pricing-footer') . ']');
          if (!$footer) {
            $footer = $card->appendChild($doc->createElement('footer'));
            $footer->setAttribute('class', 'st-pricing-footer');
          }
          $button = $footer->appendChild($doc->createElement('a'));
          $button->setAttribute('class', 'st-pricing-button');
          $button->setAttribute('href', '#');
        }
        if (array_key_exists('button_text', $plan)) {
          $this->setText($button, $plan['button_text']);
          if ($button->hasAttribute('data-st-button-text')) {
            $button->setAttribute('data-st-button-text', (string) $plan['button_text']);
          }
        }
        if (array_key_exists('button_url', $plan)) {
          if ($button->nodeName !== 'a') {
            throw new InvalidArgumentException('This plan\'s button is a WooCommerce or form button: change its link in the pricing editor.');
          }
          $button->setAttribute('href', $plan['button_url'] === null || $plan['button_url'] === '' ? '#' : (string) $plan['button_url']);
        }
      }
      if (array_key_exists('badge', $plan)) {
        $badge = $first('.//*[' . $this->has('st-pricing-badge') . ']');
        if ($plan['badge'] === null || $plan['badge'] === '' || $plan['badge'] === false) {
          if ($badge) {
            $badge->parentNode->removeChild($badge);
          }
        } else {
          if (!$badge) {
            $badge = $doc->createElement('span');
            $badge->setAttribute('class', 'st-pricing-badge');
            $badge->setAttribute('data-horizontal-align', 'left');
            $badge->setAttribute('data-vertical-align', 'top');
            $badge->setAttribute('style', 'top:0;right:0;left:0;padding:5px 11px;border-radius:0;line-height:1.3;');
            $card->insertBefore($badge, $card->firstChild);
          }
          $this->setText($badge, $plan['badge']);
        }
      }
      if (array_key_exists('highlighted', $plan)) {
        $classes = array_filter(preg_split('/\s+/', $card->getAttribute('class')), function ($c) {
          return $c !== '' && $c !== 'st-pricing-featured';
        });
        if ($plan['highlighted']) {
          $classes[] = 'st-pricing-featured';
        }
        $card->setAttribute('class', implode(' ', $classes));
      }
    }
  }

  private function setText($node, $text)
  {
    if (!$node) {
      return;
    }
    while ($node->firstChild) {
      $node->removeChild($node->firstChild);
    }
    $node->appendChild($node->ownerDocument->createTextNode((string) $text));
  }

  // -------------------------------------------------------------------------
  // Checks
  // -------------------------------------------------------------------------

  private function checkTemplate($template)
  {
    $all = $this->templates();
    if (!isset($all[$template])) {
      throw new InvalidArgumentException('template: give one of ' . implode(', ', array_keys($all)) . '.');
    }
    if (empty($all[$template]['available'])) {
      throw new InvalidArgumentException(sprintf('The %s theme is available in Data Tables PRO (with an active licence).', $template));
    }
  }

  /**
   * @param array $plan
   * @param string $where For the messages
   * @param bool $new A new plan needs a name
   */
  private function checkPlan(array &$plan, $where, $new)
  {
    foreach (array_keys($plan) as $key) {
      if (!in_array($key, self::PLAN_KEYS, true)) {
        throw new InvalidArgumentException(sprintf('%s.%s: unknown. Plan keys: %s.', $where, $key, implode(', ', self::PLAN_KEYS)));
      }
    }
    if ($new && (!isset($plan['name']) || trim((string) $plan['name']) === '')) {
      throw new InvalidArgumentException($where . '.name: give the plan name.');
    }
    if ((isset($plan['price_yearly']) || isset($plan['period_yearly'])) && empty($this->capabilities()['toggle'])) {
      throw new InvalidArgumentException('Yearly prices (the monthly/yearly switcher) are available in Data Tables PRO (with an active licence).');
    }
    foreach (['name' => 100, 'description' => 300, 'price' => 40, 'period' => 60, 'price_yearly' => 40, 'period_yearly' => 60, 'button_text' => 80, 'badge' => 60] as $key => $max) {
      if (!array_key_exists($key, $plan) || $plan[$key] === null) {
        continue;
      }
      if (!is_scalar($plan[$key])) {
        throw new InvalidArgumentException(sprintf('%s.%s: give a text.', $where, $key));
      }
      $plan[$key] = trim(wp_strip_all_tags((string) $plan[$key]));
      if ((function_exists('mb_strlen') ? mb_strlen($plan[$key]) : strlen($plan[$key])) > $max) {
        throw new InvalidArgumentException(sprintf('%s.%s: at most %d characters.', $where, $key, $max));
      }
    }
    if (array_key_exists('features', $plan)) {
      if (!is_array($plan['features']) || count($plan['features']) > 40) {
        throw new InvalidArgumentException($where . '.features: give a list of up to 40 texts.');
      }
      $plan['features'] = array_values(array_filter(array_map(function ($f) {
        return is_scalar($f) ? trim(wp_strip_all_tags((string) $f)) : '';
      }, $plan['features']), 'strlen'));
    }
    if (array_key_exists('button_url', $plan) && $plan['button_url'] !== null && $plan['button_url'] !== '') {
      $url = trim((string) $plan['button_url']);
      if (!preg_match('#^(https?://|/|\#|mailto:|tel:)#i', $url) || preg_match('/["<>\s]/', $url)) {
        throw new InvalidArgumentException($where . '.button_url: give an address starting with https://, /, #, mailto: or tel:.');
      }
      $plan['button_url'] = esc_url_raw($url, ['http', 'https', 'mailto', 'tel']) ?: $url;
    }
    if (array_key_exists('highlighted', $plan)) {
      $plan['highlighted'] = (bool) $plan['highlighted'] && $plan['highlighted'] !== 'false';
    }
  }
}

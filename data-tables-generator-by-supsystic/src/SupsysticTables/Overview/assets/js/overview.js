/*! Data Tables: the moving pictures of the Overview (the turning tables, the sorting rows, the price switch, the cart).
 *  They run only while they are on screen, and not at all for visitors who ask for less motion. The same page as the
 *  Overview of Photo Gallery by Supsystic. */
(function () {
  'use strict';
  // the script is printed in the head of the page: it starts once the page is there
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }
  function run() {
  var root = document.querySelector('[data-dtgs-ov]');
  if (!root) {
    return;
  }
  var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var timers = [];
  function every(ms, fn, box) {
    fn();
    if (still) {
      return;
    }
    var id = null;
    function start() { if (!id) { id = setInterval(fn, ms); } }
    function stop() { clearInterval(id); id = null; }
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (entries) { entries[0].isIntersecting && !document.hidden ? start() : stop(); }).observe(box);
    } else {
      start();
    }
    timers.push({ start: start, stop: stop, box: box });
  }
  document.addEventListener('visibilitychange', function () {
    timers.forEach(function (t) { document.hidden ? t.stop() : t.start(); });
  });

  // the tables that turn
  var flow = root.querySelector('[data-dtgs-ov-flow]');
  if (flow) {
    var cards = [].slice.call(flow.querySelectorAll('.dtgs-ov-sc')), c = 0;
    every(3000, function () {
      cards.forEach(function (card, i) {
        var d = ((i - c) % cards.length + cards.length) % cards.length;
        if (d > cards.length / 2) { d -= cards.length; }
        var a = Math.abs(d);
        card.style.transform = 'translate(-50%,-50%) translateX(' + d * 34 + '%) translateZ(' + -a * 150 + 'px) rotateY(' + -d * 28 + 'deg)';
        card.style.zIndex = 10 - a;
        card.style.opacity = a > 2 ? 0 : 1 - a * 0.12;
        card.style.filter = a ? 'saturate(.85)' : 'none';
      });
      c++;
    }, flow);
  }

  // the data table: the rows sort by the score, then back to their order
  [].forEach.call(root.querySelectorAll('[data-dtgs-ov-sort]'), function (box) {
    var rows = [].slice.call(box.querySelectorAll('.dtgs-ov-mt-r')), sorted = false;
    function place() {
      var head = box.querySelector('.dtgs-ov-mt-h'), top = head.offsetTop + head.offsetHeight, h = rows[0].offsetHeight;
      var order = rows.slice();
      if (sorted) {
        order.sort(function (x, y) { return y.getAttribute('data-v') - x.getAttribute('data-v'); });
      }
      order.forEach(function (row, i) { row.style.top = top + i * h + 'px'; });
    }
    every(2600, function () { place(); sorted = !sorted; }, box);
    window.addEventListener('resize', place);
  });

  // the pricing table: Monthly and Yearly take turns
  [].forEach.call(root.querySelectorAll('[data-dtgs-ov-price]'), function (box) {
    var tabs = box.querySelectorAll('.dtgs-ov-pr-sw i'), prices = box.querySelectorAll('strong[data-m]'), yearly = false, first = true;
    every(2800, function () {
      if (first) { first = false; return; }
      yearly = !yearly;
      tabs[0].classList.toggle('is-on', !yearly);
      tabs[1].classList.toggle('is-on', yearly);
      [].forEach.call(prices, function (p) {
        p.classList.add('is-turn');
        setTimeout(function () {
          p.textContent = p.getAttribute(yearly ? 'data-y' : 'data-m');
          p.classList.remove('is-turn');
        }, 220);
      });
    }, box);
  });

  // the WooCommerce table: one product after another goes to the cart
  [].forEach.call(root.querySelectorAll('[data-dtgs-ov-woo]'), function (box) {
    var buttons = box.querySelectorAll('.dtgs-ov-wo-r u'), count = box.querySelector('.dtgs-ov-wo-cart b'), n = 0, first = true;
    every(1700, function () {
      if (first) { first = false; return; }
      var b = buttons[n % buttons.length];
      b.classList.add('is-hit');
      setTimeout(function () { b.classList.remove('is-hit'); }, 450);
      n++;
      count.textContent = String(n % 10);
      count.classList.add('is-up');
      setTimeout(function () { count.classList.remove('is-up'); }, 300);
    }, box);
  });

  // What's new: the Changelog of readme.txt in a window (the button of the help row and the link of the strip)
  var newsBtns = root.querySelectorAll('[data-dtgs-ov-news]');
  var news = root.querySelector('[data-dtgs-ov-news-box]');
  [].forEach.call(newsBtns, function (btn) {
    if (!news || typeof news.showModal !== 'function') {
      btn.hidden = true;
      return;
    }
    btn.addEventListener('click', function () {
      news.showModal();
      var body = news.querySelector('.dtgs-ov-news-body');
      if (body) { body.scrollTop = 0; }
    });
  });
  if (news) {
    news.addEventListener('click', function (e) {
      // the close button, or a click on the dimmed page around the window
      if (e.target.closest('[data-dtgs-ov-news-close]') || e.target === news) { news.close(); }
    });
  }

  // The strip of the latest version: open and fold it; the cross closes it for this version
  var strip = root.querySelector('[data-dtgs-ov-wn]');
  if (strip) {
    var toggle = strip.querySelector('[data-dtgs-ov-wn-toggle]');
    var body = strip.querySelector('.dtgs-ov-wn-body');
    toggle.addEventListener('click', function () {
      var open = body.hidden;
      body.hidden = !open;
      strip.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    strip.querySelector('[data-dtgs-ov-wn-close]').addEventListener('click', function () {
      strip.style.maxHeight = strip.offsetHeight + 'px';
      // the next frame: from the height it has to none
      requestAnimationFrame(function () { strip.classList.add('is-gone'); });
      setTimeout(function () { strip.remove(); }, still ? 0 : 400);
      var data = new URLSearchParams();
      data.append('action', 'supsystic-tables');
      data.append('route[module]', 'overview');
      data.append('route[action]', 'closeNews');
      data.append('nonce', strip.getAttribute('data-nonce'));
      data.append('version', strip.getAttribute('data-version'));
      if (window.fetch) {
        window.fetch(strip.getAttribute('data-ajax-url'), { method: 'POST', credentials: 'same-origin', body: data }).catch(function () {});
      }
    });
  }
  root.classList.add('is-ready');

  // Server check: the details open under the line
  var sys = root.querySelector('[data-dtgs-ov-sys]');
  var server = document.getElementById('dtgs-ov-server');
  if (sys && server) {
    sys.addEventListener('click', function () {
      server.hidden = !server.hidden;
      sys.setAttribute('aria-expanded', server.hidden ? 'false' : 'true');
    });
  }
  }
})();

/**
 * Small helpers of the look of the plugin pages (Design module).
 *
 * 1. The old jQuery UI dialogs of the plugin often give every button the same look. When a dialog opens, the buttons
 *    that only close it (Cancel, Close, No, Back) are marked plain, so the action button is the only colored one;
 *    where no button is marked primary, the first other button is the main one. It runs a tick later: the plugin's
 *    own handler of the same event sets the classes of the buttons first.
 * 2. File fields become a drop zone: an icon, "Drop a file here", the types it takes, and the chosen file with its size
 *    and a cross. The field itself stays where the code of the plugin finds it: it lies over the zone, invisible, so a
 *    click and a dropped file reach it as before, and its change event is the same.
 */
(function ($) {
  'use strict';

  var plain = /^(cancel|close|no|back|отмена|закрыть|нет|назад)$/i;
  // the translations of the plugin (app/JsL10n.php); the texts stay English where they are not printed
  var dtgsT = typeof window.dtgsT === 'function' ? window.dtgsT : function (text) { return text; };

  $(document).on('dialogopen', function (event) {
    var $dialog = $(event.target).closest('.ui-dialog');
    setTimeout(function () {
      // The plugin's own buttons are translated, so their labels are compared too
      var translated = [dtgsT('Cancel'), dtgsT('Close'), dtgsT('No'), dtgsT('Back')];
      var $buttons = $dialog.find('.ui-dialog-buttonset button');
      $buttons.each(function () {
        var $button = $(this),
          label = $.trim($button.text());
        $button.toggleClass('dtgs-dlg-plain', plain.test(label) || translated.indexOf(label) !== -1);
      });
      var $actions = $buttons.not('.dtgs-dlg-plain');
      $buttons.removeClass('dtgs-dlg-main');
      if ($actions.length && !$actions.filter('.button-primary').length) {
        $actions.first().addClass('dtgs-dlg-main');
      }
      enhanceFiles($dialog[0]);
    }, 0);
  });

  /* ---------- file fields as drop zones ---------- */
  var ICON_UP = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>';
  var ICON_FILE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>';
  var ICON_X = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
  // the types of the import of data: the file type chosen above the field
  var IMPORT_TYPES = { csv: 'CSV', xls: 'XLS, XLSX', json: 'JSON' };

  function esc(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function size(bytes) {
    if (bytes < 1024) {
      return bytes + ' B';
    }
    return bytes < 1048576 ? Math.round(bytes / 1024) + ' KB' : (bytes / 1048576).toFixed(1) + ' MB';
  }

  function typesOf(input) {
    var own = input.getAttribute('data-dtgs-types');
    if (own) {
      return own;
    }
    // a form put back to its start (after an import) leaves no name of an old file
    if (input.form) {
      input.form.addEventListener('reset', function () { setTimeout(function () { refresh(zone); }, 0); });
    }
    var dialog = input.closest('#stbImportDialog');
    if (dialog) {
      var checked = dialog.querySelector('input[name="extension"]:checked');
      return checked && IMPORT_TYPES[checked.value] ? IMPORT_TYPES[checked.value] : '';
    }
    var accept = input.getAttribute('accept') || '';
    return accept
      .split(',')
      .map(function (a) { return a.trim(); })
      .filter(function (a) { return a.charAt(0) === '.'; })
      .map(function (a) { return a.slice(1).toUpperCase(); })
      .join(', ');
  }

  function refresh(zone) {
    var input = zone.querySelector('input[type="file"]');
    var file = input.files && input.files[0];
    zone.classList.toggle('has-file', !!file);
    zone.querySelector('.dtgs-drop-file').hidden = !file;
    zone.querySelector('.dtgs-drop-ask').hidden = !!file;
    if (file) {
      zone.querySelector('.dtgs-drop-name').textContent = file.name;
      zone.querySelector('.dtgs-drop-size').textContent = size(file.size);
    }
    var types = typesOf(input);
    var hint = zone.querySelector('.dtgs-drop-types');
    hint.textContent = types;
    hint.hidden = !types;
  }

  function enhance(input) {
    if (input.getAttribute('data-dtgs-drop') || input.hidden || input.closest('.dtgs-drop')) {
      return;
    }
    // a field the plugin keeps hidden and opens from a button of its own stays as it is
    if (input.style.display === 'none' || window.getComputedStyle(input).display === 'none') {
      return;
    }
    input.setAttribute('data-dtgs-drop', '1');
    var zone = document.createElement('div');
    zone.className = 'dtgs-drop dtgs-ui';
    input.parentNode.insertBefore(zone, input);
    zone.appendChild(input);
    zone.insertAdjacentHTML(
      'beforeend',
      '<span class="dtgs-drop-ask"><span class="dtgs-drop-ic">' + ICON_UP + '</span>' +
        '<span class="dtgs-drop-txt"><b>' + esc(dtgsT('Drop a file here')) + '</b><span>' + esc(dtgsT('or click to choose it')) + '</span></span>' +
        '<small class="dtgs-drop-types" hidden></small></span>' +
        '<span class="dtgs-drop-file" hidden><span class="dtgs-drop-ic">' + ICON_FILE + '</span>' +
        '<span class="dtgs-drop-txt"><b class="dtgs-drop-name"></b><span class="dtgs-drop-size"></span></span>' +
        '<button type="button" class="dtgs-drop-x" title="' + esc(dtgsT('Remove the file')) + '" aria-label="' + esc(dtgsT('Remove the file')) + '">' + ICON_X + '</button></span>'
    );
    input.addEventListener('change', function () { refresh(zone); });
    // the dashed frame lights up while a file is held over it
    ['dragenter', 'dragover'].forEach(function (name) {
      input.addEventListener(name, function () { zone.classList.add('is-over'); });
    });
    ['dragleave', 'drop'].forEach(function (name) {
      input.addEventListener(name, function () { zone.classList.remove('is-over'); });
    });
    input.addEventListener('focus', function () { zone.classList.add('is-focus'); });
    input.addEventListener('blur', function () { zone.classList.remove('is-focus'); });
    zone.querySelector('.dtgs-drop-x').addEventListener('click', function (e) {
      e.preventDefault();
      input.value = '';
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    var dialog = input.closest('#stbImportDialog');
    if (dialog) {
      $(dialog).on('change ifChecked', 'input[name="extension"]', function () { refresh(zone); });
    }
    refresh(zone);
  }

  function enhanceFiles(root) {
    if (!root || !root.querySelectorAll) {
      return;
    }
    [].forEach.call(root.querySelectorAll('input[type="file"]'), function (input) {
      // a field already made a zone: its file may have been cleared by the code of the plugin
      var zone = input.closest('.dtgs-drop');
      if (zone) {
        refresh(zone);
      } else {
        enhance(input);
      }
    });
  }

  $(function () {
    enhanceFiles(document.querySelector('.supsystic-plugin'));
    // The editors: the shortcode of the table goes to the top bar, before the light / dark switch, so it stays in
    // sight while the page scrolls (as the code button of the builders of Photo Gallery). The same elements move,
    // so the code of the plugin (copy, the kind of shortcode) finds them as before.
    // On a narrow screen it stays under the title: the top bar has no room there.
    var row = document.querySelector('.dtgs-editor .stb-table-header .stb-shortcode-row');
    var bar = document.querySelector('.supsystic-plugin .supsystic-breadcrumbs');
    if (row && bar && window.matchMedia) {
      var home = document.createComment('shortcode');
      row.parentNode.insertBefore(home, row);
      var wide = window.matchMedia('(min-width: 901px)');
      var place = function () {
        if (wide.matches) {
          row.classList.add('dtgs-bar-shortcode');
          bar.classList.add('has-shortcode');
          bar.insertBefore(row, bar.querySelector('.dtgs-ui-theme'));
        } else {
          row.classList.remove('dtgs-bar-shortcode');
          bar.classList.remove('has-shortcode');
          home.parentNode.insertBefore(row, home);
        }
      };
      place();
      if (wide.addEventListener) {
        wide.addEventListener('change', place);
      } else if (wide.addListener) {
        wide.addListener(place);
      }
    }
  });
})(jQuery);

/**
 * Lesson tables: click "Date" or "Lesson" in the header row to sort.
 * Click again to reverse. Dates come from the row's potw-sort-YYYYMMDD class;
 * lessons sort alphabetically with numbers in order (Acts 2 before Acts 10).
 */
(function () {
  var collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });

  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

  function dateKey(li) {
    var m = li.className.match(/potw-sort-(\d+)/);
    return m ? parseInt(m[1], 10) : 0;
  }

  function titleKey(li) {
    var t = li.querySelector('.wp-block-post-title');
    return t ? t.textContent.trim().replace(/^[^\p{L}\p{N}]+/u, '').replace(/^the\s+/i, '') : ''; // ignore leading quotes and "The"
  }

  /**
   * Study tables, Themes and book pages: a divider row with the year above the lessons of that year (the
   * running study on Current Session: the month they meet), in date order only. Sorted by title, the
   * rows go away and the dates show their year again (see .has-year-rows).
   */
  function yearRows(list, byDate) {
    list.querySelectorAll(':scope > .potw-year-row').forEach(function (r) { r.remove(); });
    var rows = Array.prototype.slice.call(list.querySelectorAll(':scope > li.wp-block-post'));
    var on = byDate && rows.length && document.querySelector('.potw-sessions, .category:not(.potw-no-date)') && !list.querySelector('.potw-file-year') &&
      rows.every(function (r) { return dateKey(r) > 0; });
    list.classList.toggle('has-year-rows', !!on);
    if (!on) return;
    var byMonth = document.body.classList.contains('potw-meeting-days');
    var last = '';
    rows.forEach(function (r) {
      var m = r.className.match(/potw-meets-(\d{4})(\d\d)/);
      var key = String(dateKey(r));
      var y = byMonth && m ? m[1] : key.slice(0, 4);
      var label = byMonth ? MONTHS[(m ? m[2] : key.slice(4, 6)) - 1] + ' ' + y : y;
      if (label === last) return;
      last = label;
      var li = document.createElement('li');
      li.className = 'potw-year-row';
      li.textContent = label;
      list.insertBefore(li, r);
    });
  }

  function setup(list) {
    var head = list.querySelector(':scope > .potw-list-head');
    if (!head || head.dataset.sortable) return;
    head.dataset.sortable = '1';
    head.removeAttribute('aria-hidden');

    var cols = [
      { el: head.children[0], key: 'date' },
      { el: head.children[1], key: 'title' }
    ];
    var state = { key: null, dir: 1 };
    yearRows(list, true);

    cols.forEach(function (col) {
      if (!col.el) return;
      var label = col.el.textContent;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'potw-sort-btn';
      btn.innerHTML = '<span>' + label + '</span><span class="potw-sort-btn__icon" aria-hidden="true"></span>';
      btn.setAttribute('aria-label', 'Sort by ' + label.toLowerCase());
      col.el.textContent = '';
      col.el.appendChild(btn);

      btn.addEventListener('click', function () {
        state.dir = state.key === col.key ? -state.dir : (col.key === 'date' ? -1 : 1);
        state.key = col.key;
        var rows = Array.prototype.slice.call(list.querySelectorAll(':scope > li.wp-block-post'));
        rows.sort(function (a, b) {
          var c = col.key === 'date'
            ? dateKey(a) - dateKey(b) || collator.compare(titleKey(a), titleKey(b))
            : collator.compare(titleKey(a), titleKey(b)) || dateKey(a) - dateKey(b);
          return c * state.dir;
        });
        rows.forEach(function (r) { list.appendChild(r); });
        yearRows(list, col.key === 'date');
        cols.forEach(function (c) {
          var b = c.el && c.el.querySelector('.potw-sort-btn');
          if (!b) return;
          b.classList.remove('is-asc', 'is-desc');
          if (c.key === state.key) b.classList.add(state.dir > 0 ? 'is-asc' : 'is-desc');
        });
      });
    });
  }

  function init() {
    document.querySelectorAll('.post-view-area .wp-block-post-template').forEach(setup);
  }

  // grid-list.js adds the header row on DOMContentLoaded; run just after it.
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { setTimeout(init, 0); });
  } else {
    setTimeout(init, 0);
  }
})();

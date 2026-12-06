/* Ellowyn Chronicles — site behaviour (jQuery) */
$(function () {
  // ── Sidebar drawer (mobile) ────────────────────────────────────────────
  var $toggle = $('#sidebarToggle'), $nav = $('#sidenav'), $overlay = $('#sidenavOverlay');
  function setNav(open) {
    $nav.toggleClass('open', open);
    $overlay.toggleClass('open', open);
    $toggle.attr('aria-expanded', String(open));
  }
  $toggle.on('click', function () { setNav(!$nav.hasClass('open')); });
  $overlay.on('click', function () { setNav(false); });
  $nav.find('a').on('click', function () { setNav(false); });
  $(document).on('keydown', function (e) { if (e.key === 'Escape') setNav(false); });

  // ── Blight Track (13 cells: 5 safe, 5 grim, 3 forsaken) ────────────────
  var $track = $('#blighttrack');
  if ($track.length) {
    var zones = [].concat(Array(5).fill('safe'), Array(5).fill('grim'), Array(3).fill('forsaken'));
    $.each(zones, function (i, z) {
      $('<div class="cell ' + z + '"></div>').css('--i', i).text(i + 1).appendTo($track);
    });
  }

  // ── Live search + tag filter on card pages ─────────────────────────────
  var $cards = $('.js-card');
  if ($cards.length < 6) return;
  var tags = [];
  $cards.each(function () { var t = $(this).data('tag'); if (t && tags.indexOf(t) < 0) tags.push(t); });

  var $bar = $('<div class="card-filter"></div>');
  var $input = $('<input type="search" class="form-control" placeholder="Search this page…" aria-label="Search cards">');
  var $count = $('<span class="card-filter-count"></span>');
  $bar.append($input);
  if (tags.length > 1 && tags.length <= 12) {
    var $sel = $('<select class="form-select" aria-label="Filter"><option value="">All</option></select>');
    $.each(tags, function (_, t) { $sel.append($('<option></option>').val(t).text(t)); });
    $bar.append($sel);
  }
  $bar.append($count);
  var $anchor = $('main .dl-btn-wrap, main .dl-row').first();
  if ($anchor.length) $anchor.after($bar); else $('main header.hero').after($bar);

  function apply() {
    var q = $.trim($input.val()).toLowerCase(), tag = $bar.find('select').val() || '', shown = 0;
    $cards.each(function () {
      var $c = $(this);
      var ok = (!q || String($c.data('search')).indexOf(q) > -1) && (!tag || $c.data('tag') === tag);
      $c.toggle(ok);
      if (ok) shown++;
    });
    // hide a section heading (and its blurb) when none of its cards match
    $('main h2').each(function () {
      var $h = $(this), $sib = $h.nextUntil('h2'), has = $sib.filter('.js-card, .row').find('.js-card:visible').length
        + $sib.filter('.js-card:visible').length;
      var anyCards = $sib.filter('.js-card').length + $sib.filter('.row').find('.js-card').length;
      if (anyCards) { $h.toggle(has > 0); $sib.filter('p.muted').toggle(has > 0); }
    });
    $count.text(q || tag ? shown + ' of ' + $cards.length + ' shown' : '');
  }
  $input.on('input', apply);
  $bar.on('change', 'select', apply);
});

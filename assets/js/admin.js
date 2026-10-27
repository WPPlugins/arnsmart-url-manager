/**
 * Linkix Admin JavaScript — v2.2
 *
 * All handlers are wrapped in separate jQuery(function($){...}) blocks
 * so each feature is self-contained and easy to locate.
 *
 * Sections:
 *   1. Shared Helpers         — showMessage, copyText, postAction, escapeHtml
 *   2. Meta Box — Panel       — renderPanel (builds the permalink/shortlink meta box DOM)
 *   3. Meta Box — Advisor     — renderAdvisor, setAdvisorState, scheduleAdvisor
 *   4. Meta Box — AJAX Actions — create/copy/regenerate shortlink, save/reset permalink
 *   5. Shortlinks Page        — live search + status filter for .linkix-short-card list
 *   6. Tab System             — generic .linkix-tab-nav / .linkix-tab-panel switcher
 *   7. License Page           — activate / refresh / deactivate / clear-local AJAX
 *   8. Smart App Links Form   — preset selector syncs field visibility and placeholders
 *   9. Bio Pages — Media Picker  — wp.media frame for image selection
 *  10. Bio Pages — Tab Nav    — [data-linkix-tabs] scoped tab switching with scroll
 *  11. Bio Pages — BG Mode    — gradient second-color field show/hide toggle
 */


/* ══════════════════════════════════════════════ */
/* │ 1. SHARED HELPERS                          │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){
  // Guard against double-initialization (e.g. from multiple script includes)
  if (window.LinkixAdminInit) { return; }
  window.LinkixAdminInit = true;

  /**
   * Show a success or error message inside a .linkix-panel.
   * The message bar is a hidden .linkix-message div already in the DOM.
   *
   * @param {jQuery} $panel  The panel element that contains .linkix-message
   * @param {string} text    Message text to display
   * @param {string} type    'error' for error styling, anything else = success
   */
  function showMessage($panel, text, type){
    const $msg = $panel.find('.linkix-message');
    $msg.removeClass('notice-success notice-error')
        .addClass(type === 'error' ? 'notice-error' : 'notice-success')
        .text(text)
        .show();
  }

  /**
   * Copy text to the clipboard.
   * Uses the modern Clipboard API when available; falls back to execCommand.
   *
   * @param  {string} text  Text to copy
   * @return {Promise}
   */
  function copyText(text){
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    const input = document.createElement('input');
    input.value = text;
    document.body.appendChild(input);
    input.select();
    try {
      document.execCommand('copy');
      document.body.removeChild(input);
      return Promise.resolve();
    } catch (e) {
      document.body.removeChild(input);
      return Promise.reject(e);
    }
  }

  /**
   * Send a POST request to the WP admin-ajax.php endpoint.
   * Automatically attaches the action name and security nonce.
   *
   * @param  {string} action   The wp_ajax_{action} hook name
   * @param  {Object} payload  Extra data to merge into the POST body
   * @return {jqXHR}
   */
  function postAction(action, payload){
    return $.post(
      LinkixAdmin.ajaxUrl,
      Object.assign({ action: action, nonce: LinkixAdmin.nonce }, payload)
    );
  }

  /**
   * Escape a value for safe insertion as HTML text content.
   *
   * @param  {*} value
   * @return {string}
   */
  function escapeHtml(value){
    return String(value == null ? '' : value)
      .replace(/&/g,  '&amp;')
      .replace(/</g,  '&lt;')
      .replace(/>/g,  '&gt;')
      .replace(/"/g,  '&quot;')
      .replace(/'/g,  '&#039;');
  }


/* ══════════════════════════════════════════════ */
/* │ 2. META BOX — PANEL RENDERER               │ */
/* ══════════════════════════════════════════════ */

  /**
   * Rebuild the permalink/shortlink meta box from fresh server data.
   * Called after any successful AJAX action that modifies the post's link data.
   * Renders: main URL, custom permalink input, short link display, metadata grid.
   *
   * The panel is built from DOM nodes: server values are only ever set through
   * .val(), .attr() or .text(), so they are never parsed as HTML.
   *
   * @param {jQuery} $panel  The .linkix-panel meta box container
   * @param {Object} data    Response data from the server (short_url, main_url, etc.)
   */
  function renderPanel($panel, data){
    const hasLink   = !!data.short_url;
    const hasCustom = !!data.has_custom_permalink;
    const postId    = String(data.post_id == null ? '' : data.post_id);

    /**
     * A paragraph with a bold title, a line break and the given content node.
     */
    function titledParagraph(title, $content){
      return $('<p>').append(
        $('<strong>').text(title),
        $('<br>'),
        $content
      );
    }

    /**
     * A meta box button that carries the post ID for the AJAX handlers.
     */
    function postButton(className, label){
      return $('<button>', { type: 'button', 'class': className, 'data-post-id': postId }).text(label);
    }

    /**
     * One cell of the metadata grid.
     */
    function metaCell(label, valueClass, value){
      return $('<div>').append(
        $('<span>', { 'class': 'linkix-label' }).text(label),
        $('<strong>', { 'class': valueClass }).text(String(value == null ? '' : value))
      );
    }

    const nodes = [];

    // Main (canonical) URL — read-only
    nodes.push(titledParagraph(
      'Main URL',
      $('<input>', { type: 'text', readonly: true, 'class': 'widefat linkix-main-url' }).val(data.main_url || '')
    ));

    // Custom permalink input + save/reset buttons
    nodes.push($('<div>', { 'class': 'linkix-permalink-section' }).append(
      titledParagraph(
        'Custom Permalink',
        $('<input>', {
          type: 'text',
          'class': 'widefat linkix-permalink-input',
          placeholder: '/knowledge/sample-post/'
        }).val(data.custom_path || '')
      ),
      $('<p>', { 'class': 'description' }).text('Enter a relative path. Reserved and duplicate paths are blocked automatically.'),
      $('<p>', { 'class': 'linkix-actions' }).append(
        postButton('button button-secondary linkix-save-permalink', 'Save Permalink'),
        document.createTextNode(' '),
        postButton('button linkix-reset-permalink', 'Reset')
      )
    ));

    // Short link display (or create prompt if none exists yet)
    if (hasLink) {
      nodes.push(titledParagraph(
        'Short Link',
        $('<input>', { type: 'text', readonly: true, 'class': 'widefat linkix-short-url' }).val(data.short_url)
      ));
      nodes.push($('<p>', { 'class': 'linkix-actions' }).append(
        $('<button>', { type: 'button', 'class': 'button button-secondary linkix-copy-shortlink' }).text('Copy'),
        document.createTextNode(' '),
        $('<a>', { 'class': 'button button-secondary', target: '_blank', href: data.short_url }).text('Open'),
        document.createTextNode(' '),
        postButton('button linkix-regenerate-shortlink', 'Regenerate')
      ));
    } else {
      nodes.push(titledParagraph('Short Link', $('<em>').text('Short link not created yet.')));
      nodes.push($('<p>', { 'class': 'linkix-actions' }).append(
        postButton('button button-primary linkix-create-shortlink', 'Create Short Link')
      ));
    }

    // Metadata grid: permalink type, short link status, hits, redirects
    nodes.push($('<div>', { 'class': 'linkix-meta-grid' }).append(
      metaCell('Permalink', 'linkix-permalink-status', hasCustom ? 'Custom' : 'Default'),
      metaCell('Short Link Status', 'linkix-status', data.status),
      metaCell('Hits', 'linkix-hit-count', data.hits),
      metaCell('Redirects', 'linkix-redirect-count', data.redirect_count)
    ));
    nodes.push($('<div>', { 'class': 'linkix-message' }).hide());

    $panel.empty().append(nodes);
  }


/* ══════════════════════════════════════════════ */
/* │ 3. META BOX — ADVISOR                      │ */
/* ══════════════════════════════════════════════ */

  /**
   * Map a score label string to one of the CSS state class names.
   * Used to color-code routing safety and readability badges.
   *
   * @param  {string} label  e.g. "Compact", "Conflict", "Readable"
   * @return {string}        CSS modifier: 'excellent' | 'good' | 'needs-improvement' | 'poor'
   */
  function stateClassForScore(label){
    label = String(label || '').toLowerCase();
    if (label.indexOf('conflict')  !== -1) return 'poor';
    if (label.indexOf('compact')   !== -1) return 'excellent';
    if (label.indexOf('readable')  !== -1 ||
        label.indexOf('stable')    !== -1 ||
        label.indexOf('good')      !== -1) return 'good';
    if (label.indexOf('long')      !== -1 ||
        label.indexOf('valid')     !== -1) return 'needs-improvement';
    return 'good';
  }

  /**
   * Update all Advisor meta box UI elements with fresh analysis data.
   * Called after a successful linkix_analyze_advisor AJAX response.
   *
   * @param {jQuery} $box  The .linkix-advisor-box container
   * @param {Object} data  Analysis result object from the server
   */
  function renderAdvisor($box, data){
    if (!$box.length) return;

    // Routing safety badge
    $box.find('.linkix-routing-badge')
        .removeClass('excellent good needs-improvement poor')
        .addClass(stateClassForScore(data.routing_safety.label))
        .html(parseInt(data.routing_safety.value, 10) + ' <em>' + data.routing_safety.label + '</em>');

    // Readability badge
    $box.find('.linkix-readability-badge')
        .removeClass('excellent good needs-improvement poor')
        .addClass(stateClassForScore(data.readability.label))
        .html(parseInt(data.readability.value, 10) + ' <em>' + data.readability.label + '</em>');

    // Duplicate risk badge (Low / Medium / High)
    $box.find('.linkix-risk-badge')
        .removeClass('low medium high na n-a')
        .addClass(String(data.duplicate_risk.level || '').toLowerCase().replace(/\s+/g, '-'))
        .text(data.duplicate_risk.level || 'Low');

    // Conflict status badge
    $box.find('.linkix-conflict-badge')
        .removeClass('excellent good needs-improvement poor')
        .addClass(stateClassForScore(data.conflict_status.label))
        .text(data.conflict_status.label || 'No hard conflict');

    // Structure hints list
    $box.find('.linkix-advisor-structure').html(
      (data.structure.hints || []).map(function(item){
        return '<li>' + escapeHtml(item) + '</li>';
      }).join('')
    );

    // Combined routing + readability notes (max 5)
    const notes = [].concat(
      data.routing_safety.reasons || [],
      data.readability.reasons    || []
    ).slice(0, 5);
    $box.find('.linkix-advisor-notes').html(
      notes.map(function(item){ return '<li>' + escapeHtml(item) + '</li>'; }).join('')
    );

    // Metadata fields
    $box.find('.linkix-locale').text(escapeHtml(String(data.locale || '').toUpperCase()));
    $box.find('.linkix-keywords').text(escapeHtml((data.keywords || []).slice(0, 5).join(', ')));
    $box.find('.linkix-intent').text(
      escapeHtml((data.intent || '').charAt(0).toUpperCase() + (data.intent || '').slice(1))
    );
    $box.find('.linkix-route-type').text(escapeHtml(data.route_type || 'Content Path'));
    $box.find('.linkix-ownership').text(escapeHtml(data.ownership || 'Content candidate'));
    $box.find('.linkix-title-alignment').text(
      escapeHtml((data.title_alignment || {}).label || 'Good')
    );
  }

  /**
   * Switch the live-state pill text and CSS class.
   *
   * @param {jQuery} $box   The .linkix-advisor-box container
   * @param {string} state  'analyzing' | 'unsaved' | 'saved'
   */
  function setAdvisorState($box, state){
    const $state = $box.find('.linkix-live-state');
    $state.removeClass('is-analyzing is-unsaved is-saved');
    if (state === 'analyzing') {
      $state.addClass('is-analyzing').text(LinkixAdmin.advisorAnalyzing);
    } else if (state === 'unsaved') {
      $state.addClass('is-unsaved').text(LinkixAdmin.advisorUnsaved);
    } else {
      $state.addClass('is-saved').text(LinkixAdmin.advisorSaved);
    }
  }

  /**
   * Read the current slug value from whichever editor field is active.
   * Checks: Linkix custom path input → Gutenberg slug field → Classic editor fields.
   *
   * @return {string}  Normalized relative path (e.g. "/my-post/") or empty string
   */
  function getEditorSlugValue(){
    const customPath = $.trim($('.linkix-metabox .linkix-permalink-input').val() || '');
    if (customPath !== '') return customPath;

    const inlineSlug = $.trim($('#new-post-slug').val() || '');
    if (inlineSlug !== '') return '/' + inlineSlug.replace(/^\/+|\/+$/g, '') + '/';

    const editableFull = $.trim($('#editable-post-name-full').text() || '');
    if (editableFull !== '') return '/' + editableFull.replace(/^\/+|\/+$/g, '') + '/';

    const editable = $.trim($('#editable-post-name').text() || '');
    if (editable !== '') return '/' + editable.replace(/^\/+|\/+$/g, '') + '/';

    return '';
  }

  // Debounce timer and in-flight XHR reference for the advisor
  let advisorTimer   = null;
  let advisorRequest = null;

  /**
   * Debounced function that fires an advisor analysis AJAX call
   * 350ms after the user stops typing in the title or permalink fields.
   */
  function scheduleAdvisor(){
    const $box = $('.linkix-advisor-box');
    if (!$box.length) return;
    const postId = parseInt($box.attr('data-post-id'), 10) || 0;
    if (!postId) return;

    const title      = $('#title').val() || $('input[name="post_title"]').val() || '';
    const customPath = getEditorSlugValue();

    setAdvisorState($box, 'unsaved');
    clearTimeout(advisorTimer);

    advisorTimer = setTimeout(function(){
      setAdvisorState($box, 'analyzing');
      if (advisorRequest && advisorRequest.readyState !== 4) { advisorRequest.abort(); }

      advisorRequest = postAction('linkix_analyze_advisor', {
        post_id: postId, title: title, custom_path: customPath
      });

      advisorRequest.done(function(resp){
        if (resp && resp.success && resp.data) {
          renderAdvisor($box, resp.data);
          setAdvisorState($box, 'unsaved');
        } else {
          setAdvisorState($box, 'saved');
        }
      }).fail(function(xhr){
        if (xhr && xhr.statusText === 'abort') { return; }
        setAdvisorState($box, 'saved');
      });
    }, 350);
  }

  // Trigger advisor re-analysis whenever the title or slug changes
  $(document).on(
    'input keyup change paste blur',
    '#title, .linkix-metabox .linkix-permalink-input, #new-post-slug',
    scheduleAdvisor
  );

  // Also re-run after the WP slug edit widget saves or cancels
  $(document).on('click', '#edit-slug-buttons .save, #edit-slug-buttons .cancel, .edit-slug', function(){
    setTimeout(scheduleAdvisor, 60);
  });


/* ══════════════════════════════════════════════ */
/* │ 4. META BOX — AJAX ACTIONS                 │ */
/* ══════════════════════════════════════════════ */

  // Create a new short link for the current post
  $(document).on('click', '.linkix-create-shortlink', function(e){
    e.preventDefault();
    const $panel = $(this).closest('.linkix-panel');
    const postId = $(this).data('post-id') || $panel.data('post-id');

    postAction('linkix_create_shortlink', { post_id: postId }).done(function(resp){
      if (resp.success) {
        if ($panel.length) {
          renderPanel($panel, resp.data);
          copyText(resp.data.short_url)
            .then(function(){ showMessage($panel, LinkixAdmin.created + ' ' + LinkixAdmin.copied, 'success'); })
            .catch(function(){ showMessage($panel, LinkixAdmin.copyFailed, 'error'); });
        } else {
          window.prompt('Short Link', resp.data.short_url);
        }
      } else {
        alert(resp.data && resp.data.message ? resp.data.message : LinkixAdmin.error);
      }
    });
  });

  // Copy the current short link URL to the clipboard
  $(document).on('click', '.linkix-copy-shortlink', function(e){
    e.preventDefault();
    const $panel = $(this).closest('.linkix-panel');
    const text   = $panel.find('.linkix-short-url').val();

    copyText(text)
      .then(function(){ showMessage($panel, LinkixAdmin.copied, 'success'); })
      .catch(function(){ showMessage($panel, LinkixAdmin.copyFailed, 'error'); });
  });

  // Regenerate the short link (creates a new slug, disables the old one)
  $(document).on('click', '.linkix-regenerate-shortlink', function(e){
    e.preventDefault();
    if (!window.confirm(LinkixAdmin.regenerateConfirm)) return;

    const $panel = $(this).closest('.linkix-panel');
    const postId = $(this).data('post-id') || $panel.data('post-id');

    postAction('linkix_regenerate_shortlink', { post_id: postId }).done(function(resp){
      if (resp.success) {
        renderPanel($panel, resp.data);
        copyText(resp.data.short_url)
          .then(function(){ showMessage($panel, LinkixAdmin.copied, 'success'); })
          .catch(function(){ showMessage($panel, LinkixAdmin.copyFailed, 'error'); });
      } else {
        alert(resp.data && resp.data.message ? resp.data.message : LinkixAdmin.error);
      }
    });
  });

  // Save a custom permalink path for the current post
  $(document).on('click', '.linkix-save-permalink', function(e){
    e.preventDefault();
    const $panel     = $(this).closest('.linkix-panel');
    const postId     = $(this).data('post-id') || $panel.data('post-id');
    const customPath = $panel.find('.linkix-permalink-input').val();

    postAction('linkix_save_permalink', { post_id: postId, custom_path: customPath }).done(function(resp){
      if (resp.success) {
        renderPanel($panel, resp.data);
        showMessage($panel, LinkixAdmin.permalinkSaved, 'success');
        setAdvisorState($('.linkix-advisor-box'), 'saved');
        scheduleAdvisor();
      } else {
        showMessage(
          $panel,
          resp.data && resp.data.message ? resp.data.message : LinkixAdmin.error,
          'error'
        );
      }
    });
  });

  // Reset a custom permalink back to the WP default slug
  $(document).on('click', '.linkix-reset-permalink', function(e){
    e.preventDefault();
    if (!window.confirm(LinkixAdmin.permalinkConfirmReset)) return;

    const $panel = $(this).closest('.linkix-panel');
    const postId = $(this).data('post-id') || $panel.data('post-id');

    postAction('linkix_reset_permalink', { post_id: postId }).done(function(resp){
      if (resp.success) {
        renderPanel($panel, resp.data);
        showMessage($panel, LinkixAdmin.permalinkReset, 'success');
        setAdvisorState($('.linkix-advisor-box'), 'saved');
        scheduleAdvisor();
      } else {
        showMessage(
          $panel,
          resp.data && resp.data.message ? resp.data.message : LinkixAdmin.error,
          'error'
        );
      }
    });
  });
});


/* ══════════════════════════════════════════════ */
/* │ 5. SHORTLINKS PAGE — SEARCH & FILTER       │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){

  /**
   * Live-search: filter visible .linkix-short-card elements by matching
   * the query string against the card's data-search attribute.
   */
  $(document).on('input', '.linkix-shortlinks-search', function(){
    const q = String($(this).val() || '').toLowerCase().trim();
    $('.linkix-short-card').each(function(){
      const hay = String($(this).attr('data-search') || '');
      $(this).toggle(!q || hay.indexOf(q) !== -1);
    });
  });

  /**
   * Status filter dropdown: show only cards matching the selected status value.
   * Combined with the current search query so both filters apply simultaneously.
   */
  $(document).on('change', '.linkix-shortlinks-filter', function(){
    const status = String($(this).val() || 'all');
    const q      = String($('.linkix-shortlinks-search').val() || '').toLowerCase().trim();

    $('.linkix-short-card').each(function(){
      const hay       = String($(this).attr('data-search') || '');
      const rowStatus = String($(this).attr('data-status')  || '');
      const searchOk  = !q      || hay.indexOf(q)   !== -1;
      const statusOk  = status === 'all' || rowStatus === status;
      $(this).toggle(searchOk && statusOk);
    });
  });

  /**
   * One-click copy for buttons with a data-copy attribute (e.g. short URL copy buttons).
   * Temporarily replaces the button text with the "Copied" confirmation string.
   */
  $(document).on('click', '.linkix-copy-direct', function(e){
    e.preventDefault();
    const text = String($(this).data('copy') || '');
    if (!text) return;
    const btn = this;

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function(){
        const old = btn.textContent;
        btn.textContent = (window.LinkixAdmin && LinkixAdmin.copied) ? LinkixAdmin.copied : 'Copied';
        setTimeout(function(){ btn.textContent = old; }, 1200);
      });
    }
  });


  /**
   * Bulk QR selection handling.
   * The toolbar form lives above the card grid, while the selected IDs live on
   * the card checkboxes. Keep them synchronized and copy the selected IDs into
   * the submitted toolbar form right before submit.
   */
  function linkixVisibleShortlinkCheckboxes(){
    return $('.linkix-short-card:visible .linkix-short-card__select input[type="checkbox"]');
  }

  function linkixSyncSelectAllState(){
    const $visible = linkixVisibleShortlinkCheckboxes();
    const checked  = $visible.filter(':checked').length;
    $('.linkix-check-all').each(function(){
      this.checked = $visible.length > 0 && checked === $visible.length;
      this.indeterminate = checked > 0 && checked < $visible.length;
    });
  }

  $(document).on('change', '.linkix-check-all', function(){
    linkixVisibleShortlinkCheckboxes()
      .prop('checked', this.checked)
      .trigger('linkix:bulk-selection-changed');
    linkixSyncSelectAllState();
  });

  $(document).on('change', '.linkix-short-card__select input[type="checkbox"]', function(){
    linkixSyncSelectAllState();
  });

  $(document).on('submit', '.linkix-qr-bulk-head', function(e){
    const $form = $(this);
    $form.find('input.linkix-bulk-selected-id').remove();

    const $selected = $('.linkix-short-card__select input[type="checkbox"]:checked');
    if (!$selected.length) {
      e.preventDefault();
      window.alert((window.LinkixAdmin && LinkixAdmin.selectShortlinks) ? LinkixAdmin.selectShortlinks : 'Please select at least one short link.');
      return false;
    }

    $selected.each(function(){
      $('<input>', {
        type: 'hidden',
        name: 'shortlink_ids[]',
        value: $(this).val(),
        class: 'linkix-bulk-selected-id'
      }).appendTo($form);
    });
  });

  linkixSyncSelectAllState();
});


/* ══════════════════════════════════════════════ */
/* │ 6. TAB SYSTEM                              │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){

  /**
   * Activate a tab panel by its key.
   * Updates the active class on both the button and the panel,
   * and persists the choice to a hidden input (for form POST) and
   * to localStorage (for the Settings page only).
   *
   * @param {jQuery} $nav  The .linkix-tab-nav element
   * @param {string} tab   The data-linkix-tab value to activate
   */
  function linkixApplyTab($nav, tab){
    if (!tab) return;

    $nav.find('.linkix-tab-button').removeClass('is-active');
    $nav.find('.linkix-tab-button[data-linkix-tab="' + tab + '"]').addClass('is-active');

    const $scope = $nav.parent();
    $scope.find('.linkix-tab-panel').removeClass('is-active');
    $scope.find('.linkix-tab-panel[data-linkix-tab-panel="' + tab + '"]').addClass('is-active');

    // Persist to hidden input (submitted with the page form)
    const $input = $scope.find('#linkix_active_tab');
    if ($input.length) $input.val(tab);

    // Also persist to localStorage on the Settings page
    if ($scope.find('.linkix-settings-layout').length && window.localStorage) {
      window.localStorage.setItem('linkix_settings_active_tab', tab);
    }
  }

  // Handle tab button clicks
  $(document).on('click', '.linkix-tab-button', function(){
    const tab = $(this).attr('data-linkix-tab');
    if (!tab) return;
    linkixApplyTab($(this).closest('.linkix-tab-nav'), tab);
  });

  // On page load: restore the previously active tab from hidden input or localStorage
  $('.linkix-tab-nav').each(function(){
    const $nav   = $(this);
    const $scope = $nav.parent();
    let tab      = $scope.find('#linkix_active_tab').val() || '';

    if (!tab && $scope.find('.linkix-settings-layout').length && window.localStorage) {
      tab = window.localStorage.getItem('linkix_settings_active_tab') || '';
    }

    // Fall back to the first tab if nothing is stored
    if (!tab && !$nav.find('.linkix-tab-button.is-active').length) {
      $nav.find('.linkix-tab-button').first().addClass('is-active');
    }

    if (!tab) {
      tab = $nav.find('.linkix-tab-button.is-active').first().attr('data-linkix-tab');
    }

    if (tab) { linkixApplyTab($nav, tab); }
  });
});


/* ══════════════════════════════════════════════ */
/* │ 8. SMART APP LINKS — PRESET FORM           │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){

  /**
   * Initialize the preset selector on the Smart App Links create/edit form.
   * When the user picks a preset (e.g. "App Store", "Google Play", "Custom"),
   * this function shows/hides the relevant fields and updates their labels
   * and placeholders to match the preset definition.
   *
   * Preset definitions are injected by PHP as window.LinkixSmartPresets.
   */
  function initSmartAppPresetForm(){
    const presetHost = document.getElementById('linkix-smart-app-presets');
    let presets = {};
    if (presetHost) {
      try { presets = JSON.parse(presetHost.getAttribute('data-presets') || '{}'); } catch (e) { presets = {}; }
    }
    const $select  = $('.linkix-smart-preset-select');
    if (!$select.length) return;

    const $title  = $('.linkix-smart-title-input');
    const $slug   = $('.linkix-smart-slug-input');
    const $helper = $('[data-helper]');

    /**
     * Sync visible fields, labels, and placeholders to the selected preset.
     *
     * @param {boolean} isPresetChange  true when triggered by a user selection change
     *                                  (clears empty inactive fields on change)
     */
    function sync(isPresetChange){
      const key       = String($select.val() || 'custom');
      const preset    = presets[key] || {};
      const fields    = Array.isArray(preset.fields) ? preset.fields : [];
      const fieldText = preset.field_text || {};

      const nextTitleAuto = String(preset.title_placeholder || '');
      const nextSlugAuto  = String(preset.slug_hint || '');

      // Show/hide each dynamic field row and update its label + placeholder
      $('.linkix-smart-field').each(function(){
        const $field            = $(this);
        const field             = String($field.attr('data-field')       || '');
        const isActive          = fields.indexOf(field) !== -1;
        const $label            = $field.find('span').first();
        const $input            = $field.find('input, textarea, select').first();
        const map               = fieldText[field] || {};
        const defaultLabel      = String($field.attr('data-label')       || '');
        const defaultPlaceholder = String($field.attr('data-placeholder') || '');
        const label             = String(map.label       || defaultLabel);
        const placeholder       = String(map.placeholder || defaultPlaceholder);

        $field.toggle(isActive);
        if ($label.length) { $label.text(label); }
        if ($input.length) { $input.attr('placeholder', placeholder); }
        // Clear inactive fields on a preset change to avoid stale data
        if (isPresetChange && !isActive && $input.length) { $input.val(''); }
      });

      // Update title input placeholder
      if ($title.length) {
        $title.attr('placeholder', nextTitleAuto);
        if (isPresetChange && !$title.val()) { $title.val(''); }
      }

      // Update slug input placeholder
      if ($slug.length) {
        $slug.attr('placeholder', nextSlugAuto);
        if (isPresetChange && !$slug.val()) { $slug.val(''); }
      }

      // Update the helper description text
      if ($helper.length) {
        $helper.text(preset.helper || (window.LinkixAdmin && LinkixAdmin.smartPresetDefault) || '');
      }
    }

    $select.off('.linkixSmartPreset');
    $select.on('change.linkixSmartPreset', function(){ sync(true); });
    sync(true);
  }

  initSmartAppPresetForm();
});


/* ══════════════════════════════════════════════ */
/* │ 9. BIO PAGES — MEDIA PICKER                │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){

  /**
   * Open the WP media library frame when a .linkix-media-pick button is clicked.
   * On selection, writes the chosen attachment URL into the adjacent
   * .linkix-bio-media-input text field.
   */
  $(document).on('click', '.linkix-media-pick', function(e){
    e.preventDefault();
    const $button = $(this);
    const $input  = $button.closest('.linkix-bio-media-row').find('.linkix-bio-media-input');

    // wp.media may be absent on non-post screens
    if (typeof wp === 'undefined' || !wp.media) return;

    const frame = wp.media({
      title:    'Select image',
      button:   { text: 'Use image' },
      multiple: false,
      library:  { type: 'image' }
    });

    frame.on('select', function(){
      const attachment = frame.state().get('selection').first().toJSON();
      if (attachment && attachment.url) {
        $input.val(attachment.url).trigger('change');
      }
    });

    frame.open();
  });
});


/* ══════════════════════════════════════════════ */
/* │ 10. BIO PAGES — TAB NAVIGATION             │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){

  /**
   * Scoped tab switcher for Bio Pages editor sections.
   * Unlike the generic tab system (section 6), this one operates inside
   * a [data-linkix-tabs] wrapper and smoothly scrolls to the active panel.
   */
  $(document).on('click', '[data-linkix-tabs] .linkix-bio-tabs__button', function(){
    const $button = $(this);
    const tab     = $button.data('tab');
    const $wrap   = $button.closest('[data-linkix-tabs]');

    // Toggle active button
    $wrap.find('.linkix-bio-tabs__button').removeClass('is-active');
    $button.addClass('is-active');

    // Toggle active panel
    $wrap.find('.linkix-bio-tabs__panel').removeClass('is-active');
    const $panel = $wrap.find('.linkix-bio-tabs__panel[data-panel="' + tab + '"]');
    $panel.addClass('is-active');

    // Scroll to the newly shown panel (with offset for WP admin bar)
    if ($panel.length) {
      $('html, body').animate(
        { scrollTop: Math.max($panel.offset().top - 140, 0) },
        120
      );
    }
  });
});


/* ══════════════════════════════════════════════ */
/* │ 11. BIO PAGES — BACKGROUND MODE TOGGLE     │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){

  /**
   * Show or hide the second background color picker based on the
   * selected background mode (solid vs. gradient).
   *
   * The second color field carries the class .linkix-bio-bg-color-2.
   * When the mode is NOT "gradient", the .is-hidden class is added,
   * hiding it via CSS (see admin.css section 22).
   */
  function linkixUpdateBioBgMode(){
    $('[data-linkix-bg-mode]').each(function(){
      const mode   = $(this).val();
      const $scope = $(this).closest('[data-panel="visual"], .linkix-bio-form');
      const $field = $scope.find('.linkix-bio-bg-color-2');
      if (!$field.length) return;

      if (mode === 'gradient') {
        $field.removeClass('is-hidden');
      } else {
        $field.addClass('is-hidden');
      }
    });
  }

  // Run on change and immediately on page load to match the saved value
  $(document).on('change', '[data-linkix-bg-mode]', linkixUpdateBioBgMode);
  linkixUpdateBioBgMode();
});

document.addEventListener('change', function (event) {
    var target = event.target;
    if (!target || target.name !== 'qr_print_template') return;
    document.querySelectorAll('.linkix-template-option').forEach(function (option) {
        option.classList.toggle('is-selected', option.contains(target) && target.checked);
    });
});

jQuery(function($){function updateLinkixGradientFields(){$('.linkix-gradient-mode').each(function(){var target=$(this).data('target'); if(!target) return; $(target).toggleClass('is-hidden', $(this).val()!=='gradient');});} $(document).on('change','.linkix-gradient-mode',updateLinkixGradientFields); updateLinkixGradientFields();

/* ══════════════════════════════════════════════ */
/* │ 12. QR FONT SUBSET PICKER                  │ */
/* ══════════════════════════════════════════════ */

  (function initQrFontPicker(){
    const $subset = $('#linkix-qr-font-subset');
    const $family = $('#linkix-qr-font-family');
    if (!$subset.length || !$family.length || typeof LinkixAdmin === 'undefined') return;

    const fontMap = LinkixAdmin.fontSubsetMap || {};

    function buildOptions(subsetKey) {
      const selectedBefore = String($family.val() || $family.data('selected') || '');
      const families = Array.isArray(fontMap[subsetKey]) && fontMap[subsetKey].length
        ? fontMap[subsetKey]
        : (Array.isArray(fontMap.all) ? fontMap.all : []);

      $family.empty();
      if (!families.length) {
        $family.append($('<option>', { value: '', text: 'No fonts found' }));
        return;
      }

      let chosen = selectedBefore && families.indexOf(selectedBefore) !== -1 ? selectedBefore : families[0];
      families.forEach(function(familyName){
        $family.append($('<option>', {
          value: familyName,
          text: familyName,
          selected: familyName === chosen
        }));
      });
      $family.data('selected', chosen);
      $family.trigger('change');
    }

    $subset.on('change', function(){
      buildOptions(String($(this).val() || 'all'));
    });

    buildOptions(String($subset.val() || 'all'));
  })();

});

/* ══════════════════════════════════════════════ */
/* │ 12. QR STUDIO — CLIENT PNG DOWNLOAD        │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){

});

/* ══════════════════════════════════════════════ */
/* │ 13. DELETE CONFIRM HANDLER                 │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){
    $(document).on('submit', '.linkix-smart-delete-form, .linkix-form-inline', function(e){
        var msg = $(this).data('confirm');
        if (!msg) {
            msg = (typeof LinkixAdmin !== 'undefined' && LinkixAdmin.redirectDeleteConfirm)
                ? LinkixAdmin.redirectDeleteConfirm
                : 'Are you sure you want to delete this item?';
        }
        if (!window.confirm(msg)) {
            e.preventDefault();
        }
    });
});


/* ══════════════════════════════════════════════ */
/* │ 12. Bio Pages — Live Preview              │ */
/* ══════════════════════════════════════════════ */

jQuery(function($){
  const $form = $('[data-linkix-bio-preview-form]');
  if (!$form.length || typeof LinkixAdmin === 'undefined') { return; }

  const $iframe = $('.linkix-bio-device__screen iframe').first();
  if (!$iframe.length) { return; }

  let previewTimer = null;
  let previewXhr = null;

  function writePreview(html){
    const frame = $iframe.get(0);
    if (!frame) { return; }
    if ('srcdoc' in frame) {
      frame.srcdoc = html;
      return;
    }
    try {
      const doc = frame.contentWindow.document;
      doc.open();
      doc.write(html);
      doc.close();
    } catch (e) {}
  }

  function queuePreview(){
    clearTimeout(previewTimer);
    previewTimer = setTimeout(function(){
      const payload = $form.serializeArray();
      payload.push({ name: 'action', value: 'linkix_bio_preview_html' });
      payload.push({ name: 'nonce', value: LinkixAdmin.nonce });

      if (previewXhr && typeof previewXhr.abort === 'function') {
        previewXhr.abort();
      }

      previewXhr = $.post(LinkixAdmin.ajaxUrl, payload)
        .done(function(response){
          if (response && response.success && response.data && response.data.html) {
            writePreview(response.data.html);
          }
        });
    }, 450);
  }

  $form.on('input change', 'input, textarea, select', queuePreview);
  queuePreview();
});

/* SEO-Prüfung: Panel im Artikel. Initialisiert an rex:ready (PJAX-fest, idempotent). */
(function ($) {
    'use strict';

    function SeoAudit($root) {
        this.$root = $root;
        this.$status = $root.find('.seo-audit__status').first();
        this.$body = $root.find('.seo-audit__body').first();
        this.busy = false;
        this.pending = null;
        this.bind();
        this.checkCopyTargets();
        if ($root.data('auto') === 1 || $root.attr('data-auto') === '1') {
            // Veralteter Stand: Hinweis „wird neu geprüft“ zeigen (ohne JS steht die noscript-Fassung da).
            this.$body.find('[data-seo-audit-stale]').prop('hidden', false);
            this.request('check', {}, null);
        }
    }

    SeoAudit.prototype.bind = function () {
        var self = this;
        this.$root.on('click', '[data-seo-audit-action="recheck"]', function (event) {
            event.preventDefault();
            self.request('check', {}, 'recheck');
        });
        this.$root.on('click', '[data-seo-audit-action="apply"]', function (event) {
            event.preventDefault();
            if (self.pending !== null) {
                self.replace(self.pending, 'panel');
            }
        });
        this.$root.on('click', '[data-seo-audit-action="copy-field"]', function (event) {
            event.preventDefault();
            self.copyField($(this).attr('data-seo-audit-field'), $(this).attr('data-seo-audit-text') || '');
        });
        this.$root.on('submit', '[data-seo-audit-form]', function (event) {
            event.preventDefault();
            var $form = $(this);
            self.request('keyword', {
                keyword: $form.find('[name="keyword"]').val(),
                synonyms: $form.find('[name="synonyms"]').val()
            }, 'save');
        });
    };

    var FIELD_SELECTORS = {
        description: '#yform-yrewrite-seo-yrewrite_description textarea',
        title: '#yform-yrewrite-seo-yrewrite_title input'
    };

    /**
     * Entwurf in ein Feld der yrewrite-Seitenleiste setzen, ohne zu speichern. Das Feld wird erst
     * beim Klick gesucht: Die Seitenleiste ist ein eigener PJAX-Container und kann ausgetauscht sein.
     */
    SeoAudit.prototype.copyField = function (name, text) {
        var selector = FIELD_SELECTORS[name];
        var $field = selector ? $(selector).first() : $();
        if (!$field.length) {
            return;
        }
        $field.val(text).trigger('input').trigger('change');
        // Zugeklappten Bereich öffnen, sonst lässt sich das Feld nicht fokussieren.
        $field.parents('.collapse:not(.in):not(.show)').each(function () {
            $(this).addClass('in show').css('height', '');
        });
        var element = $field[0];
        if (element.scrollIntoView) {
            element.scrollIntoView({ block: 'center' });
        }
        $field.trigger('focus');
        // Bestätigung in der Statuszeile des Panels (aria-live), nicht im Feld.
        this.$status.text(this.text('copied'));
    };

    /** Knöpfe „Ins Feld kopieren“ ausblenden, deren Zielfeld in der Seitenleiste fehlt. */
    SeoAudit.prototype.checkCopyTargets = function () {
        this.$root.find('[data-seo-audit-action="copy-field"]').each(function () {
            var selector = FIELD_SELECTORS[$(this).attr('data-seo-audit-field')];
            $(this).prop('hidden', !selector || !$(selector).length);
        });
    };

    SeoAudit.prototype.text = function (name) {
        return this.$root.attr('data-text-' + name) || '';
    };

    SeoAudit.prototype.setBusy = function (busy) {
        this.busy = busy;
        this.$body.attr('aria-busy', busy ? 'true' : 'false');
        this.$root.find('button').prop('disabled', busy);
        this.$status.text(busy ? this.text('loading') : '');
    };

    /**
     * @param {string} kind   'check' oder 'keyword' (data-check bzw. data-keyword mit rex-api-call und CSRF-Token)
     * @param {Object} extra  weitere POST-Felder
     * @param {?string} focus 'recheck' oder 'save': dieser Knopf bekommt nach dem Laden den Fokus
     * @param {boolean=} silent ohne Ladeanzeige und ohne Fehlermeldung (Abgleich nach PJAX)
     */
    SeoAudit.prototype.request = function (kind, extra, focus, silent) {
        var self = this;
        if (this.busy) {
            return;
        }
        var params;
        try {
            params = JSON.parse(this.$root.attr('data-' + kind) || '{}');
        } catch (e) {
            params = {};
        }
        var data = $.extend({}, params, extra, {
            type: this.$root.attr('data-type'),
            id: this.$root.attr('data-id'),
            profile: this.$root.attr('data-profile'),
            clang: this.$root.attr('data-clang')
        });
        if (silent) {
            // Nur sperren, nicht ankündigen: Ob geprüft wird, entscheidet erst der Server.
            this.busy = true;
        } else {
            // Ein angebotenes Ergebnis verfällt, die neue Prüfung ersetzt es.
            this.pending = null;
            this.clearError();
            this.setBusy(true);
        }

        $.ajax({
            url: this.$root.attr('data-url'),
            method: 'POST',
            data: data,
            dataType: 'json'
        }).done(function (response, textStatus, xhr) {
            if (silent && xhr.status === 204) {
                // Stand ist aktuell: Panel und eingegebene Werte bleiben stehen.
                self.busy = false;
                return;
            }
            if (silent) {
                self.clearError();
            }
            self.setBusy(false);
            if (!response || typeof response.html !== 'string') {
                self.fail(200, '', focus);
                return;
            }
            if (!focus && self.inUse()) {
                // Von selbst angestoßene Prüfung: Wer schon im Panel arbeitet, behält Fokus,
                // Eingaben und aufgeklappte Einträge und übernimmt das Ergebnis per Knopf.
                self.offer(response.html);
                return;
            }
            self.replace(response.html, focus);
        }).fail(function (xhr) {
            if (silent) {
                self.busy = false;
                return;
            }
            self.setBusy(false);
            var message = '';
            if (xhr.responseJSON && typeof xhr.responseJSON.error === 'string') {
                message = xhr.responseJSON.error;
            }
            self.fail(xhr.status, message, focus);
        });
    };

    /**
     * Arbeitet jemand im Panel? Fokus darin, geänderte Eingaben im Formular oder ein
     * aufgeklappter Eintrag (ab Werk ist keiner offen).
     */
    SeoAudit.prototype.inUse = function () {
        var body = this.$body[0];
        var active = document.activeElement;
        if (body && active && active !== body && $.contains(body, active)) {
            return true;
        }
        var edited = this.$body.find('[data-seo-audit-form] input').filter(function () {
            return this.value !== this.defaultValue;
        }).length > 0;

        return edited || this.$body.find('details[open]').length > 0;
    };

    /** Neues Ergebnis zurückhalten und in der Statuszeile zum Übernehmen anbieten. */
    SeoAudit.prototype.offer = function (html) {
        this.pending = html;
        this.staleOutdated();
        var $button = $('<button type="button" class="btn btn-default btn-xs" data-seo-audit-action="apply"></button>');
        $button.text(this.text('apply'));
        this.$status.empty().append(document.createTextNode(this.text('newer') + ' ')).append($button);
    };

    /**
     * Panel ersetzen und den Fokus setzen: 'save' bzw. 'recheck' auf den Knopf, 'panel' auf das Panel.
     *
     * @param {string} html
     * @param {?string} focus
     */
    SeoAudit.prototype.replace = function (html, focus) {
        this.pending = null;
        this.$body.html(html);
        this.$status.text(this.text('updated'));
        this.updateBadge();
        this.checkCopyTargets();
        if (focus) {
            var selector = focus === 'save' ? '[data-seo-audit-action="save"]'
                : (focus === 'recheck' ? '[data-seo-audit-action="recheck"]' : '[data-seo-audit-panel]');
            var $target = this.$body.find(selector).first();
            if (!$target.length) {
                $target = this.$body.find('[data-seo-audit-panel]').first();
            }
            $target.trigger('focus');
        }
        $(document).trigger('seo_audit:updated', [this.$root]);
    };

    /** Punktzahl in der Kopfzeile der Seitenleiste aus data-score des neuen Panels setzen. */
    SeoAudit.prototype.updateBadge = function () {
        var $toggle = this.$root.closest('.seo-audit-section').find('.seo-audit-toggle').first();
        var $badge = $toggle.find('[data-seo-audit-badge]').first();
        if (!$badge.length) {
            return;
        }
        var raw = String(this.$body.find('[data-seo-audit-panel]').first().attr('data-score') || '');
        var score = raw === '' ? null : parseInt(raw, 10);
        if (score !== null && isNaN(score)) {
            score = null;
        }
        // Wie Display::band() und Display::symbol() auf dem Server.
        var color = score === null ? 'grey' : (score < 50 ? 'red' : (score < 80 ? 'yellow' : 'green'));
        var glyphs = { red: '\u2715', yellow: '!', green: '\u2713', grey: '\u2013' };
        $badge.find('.seo-audit-sym').attr('class', 'seo-audit-sym seo-audit-sym--' + color).text(glyphs[color]);
        $badge.find('.seo-audit-badge__value').text(score === null ? '\u2013' : String(score));
        var sr = score === null ? String($toggle.attr('data-text-none') || '')
            : String($toggle.attr('data-text-score') || '').replace('{0}', String(score));
        $badge.find('.sr-only').text(', ' + sr);
    };

    /**
     * Nach einem Speichern per PJAX: Der Server prüft nur, wenn der Stand veraltet ist,
     * sonst antwortet er mit 204 und das Panel bleibt unverändert.
     */
    SeoAudit.prototype.refreshIfStale = function () {
        // Ein Panel ohne Ergebnis lädt gerade nach; Formulareingaben nicht überschreiben.
        if (this.busy || this.$root.find('[data-seo-audit-form] :focus').length) {
            return;
        }
        this.request('check', { stale_only: '1' }, null, true);
    };

    /** Der Hinweis „wird gerade neu geprüft“ stimmt nicht mehr: Text „möglicherweise nicht mehr aktuell“. */
    SeoAudit.prototype.staleOutdated = function () {
        this.$body.find('[data-seo-audit-stale]').each(function () {
            var $note = $(this);
            $note.text($note.attr('data-seo-audit-stale') || $note.text());
        });
    };

    SeoAudit.prototype.clearError = function () {
        this.$root.find('.seo-audit__error').remove();
    };

    /**
     * Zeigt den Fehler oberhalb des vorhandenen Panels; eingegebene Werte
     * bleiben erhalten. Gab es noch kein Panel (Nachladen schlug fehl), ersetzt
     * der Kasten den Platzhalter und bietet einen neuen Versuch an.
     */
    SeoAudit.prototype.fail = function (status, message, focus) {
        var template = status === 0 ? this.text('failed-network') : this.text('failed');
        var hasPanel = this.$body.find('[data-seo-audit-panel]').length > 0;
        var $error = $('<div class="seo-audit__error" role="alert" tabindex="-1"></div>');
        // text() statt html(): Fehlermeldungen sind immer reiner Text.
        $('<p></p>').text(template.replace('{0}', String(status))).appendTo($error);
        if (message) {
            $('<p></p>').text(message).appendTo($error);
        }
        this.clearError();
        if (hasPanel) {
            this.staleOutdated();
            this.$body.before($error);
        } else {
            var $button = $('<button type="button" class="btn btn-default btn-xs seo-audit__recheck" data-seo-audit-action="recheck"></button>');
            $button.text(this.$root.attr('data-text-retry') || '');
            $('<p class="seo-audit__actions"></p>').append($button).appendTo($error);
            this.$body.empty().before($error);
        }
        if (focus) {
            $error.trigger('focus');
        }
    };

    /**
     * „Alle Seiten prüfen“ (Übersicht): enqueue_all, dann process in Schritten,
     * bis nichts mehr offen ist. „Abbrechen“ hält nach dem laufenden Schritt an.
     */
    function SeoAuditBatch($root) {
        this.$root = $root;
        this.$start = $root.find('[data-seo-audit-batch-action="start"]');
        this.$resume = $root.find('[data-seo-audit-batch-action="resume"]');
        this.$cancel = $root.find('[data-seo-audit-batch-action="cancel"]');
        this.$progress = $root.find('.seo-audit-batch__progress');
        this.$bar = $root.find('progress');
        this.$label = $root.find('.seo-audit-batch__label');
        this.$status = $root.find('.seo-audit-batch__status');
        this.$reload = $root.find('.seo-audit-batch__reload');
        this.running = false;
        this.cancelled = false;
        this.total = 0;
        this.done = 0;
        this.remaining = 0;
        var self = this;
        this.$start.on('click', function () { self.run(true); });
        this.$resume.on('click', function () { self.run(false); });
        this.$cancel.on('click', function () {
            if (self.cancelled) {
                return;
            }
            self.cancelled = true;
            // aria-disabled statt disabled: Der Knopf behält den Fokus, bis „Fortsetzen“ ihn übernimmt.
            self.$cancel.attr('aria-disabled', 'true');
            self.say('cancelling');
        });
    }

    SeoAuditBatch.prototype.text = function (name) {
        return this.$root.attr('data-text-' + name) || '';
    };

    SeoAuditBatch.prototype.say = function (name, value) {
        // Genau 1: Einzahlfassung (data-text-<name>-one), wenn die Seite eine mitliefert.
        var template = value === 1 && this.text(name + '-one') !== '' ? this.text(name + '-one') : this.text(name);
        this.$status.text(template.replace('{0}', String(value === undefined ? '' : value)));
    };

    SeoAuditBatch.prototype.call = function (action) {
        var params;
        try {
            params = JSON.parse(this.$root.attr('data-batch') || '{}');
        } catch (e) {
            params = {};
        }

        return $.ajax({
            url: this.$root.attr('data-url'),
            method: 'POST',
            data: $.extend({}, params, { action: action }),
            dataType: 'json'
        });
    };

    /**
     * Stößt die Prüfung der ganzen Website (robots.txt, llms.txt) an. Fehler bleiben
     * still: Der Komplettlauf der Seiten hängt nicht davon ab, die Tabelle zeigt den letzten Stand.
     */
    SeoAuditBatch.prototype.checkSite = function () {
        var params;
        try {
            params = JSON.parse(this.$root.attr('data-site') || '{}');
        } catch (e) {
            params = {};
        }
        if ($.isEmptyObject(params)) {
            return;
        }
        $.ajax({
            url: this.$root.attr('data-url'),
            method: 'POST',
            data: params,
            dataType: 'json'
        });
    };

    SeoAuditBatch.prototype.render = function () {
        this.$bar.attr({ max: Math.max(1, this.total), value: Math.min(this.done, this.total) });
        var text = this.text('progress').replace('{0}', String(this.done)).replace('{1}', String(this.total));
        this.$label.text(text);
        this.$bar.attr('aria-valuetext', text);
    };

    SeoAuditBatch.prototype.setRunning = function (running) {
        this.running = running;
        this.$start.prop('disabled', running);
        this.$resume.prop('disabled', running).prop('hidden', running || this.remaining < 1);
        this.$cancel.prop('hidden', !running).removeAttr('aria-disabled');
        this.$progress.prop('hidden', false);
    };

    SeoAuditBatch.prototype.run = function (fresh) {
        var self = this;
        if (this.running) {
            return;
        }
        this.cancelled = false;
        this.stalled = false;
        this.$reload.prop('hidden', true);
        this.$status.empty();
        this.remaining = parseInt(this.$root.attr('data-queued'), 10) || 0;
        this.total = this.remaining;
        this.done = 0;
        this.setRunning(true);
        this.$cancel.trigger('focus');

        var begin = fresh
            ? this.call('enqueue_all').then(function (response) {
                self.remaining = parseInt(response.remaining, 10) || 0;
                self.total = self.remaining;
            })
            : $.Deferred().resolve().promise();

        begin.then(function () {
            if (fresh) {
                self.checkSite();
            }
            self.render();
            self.say('start');
            self.step();
        }, function (xhr) {
            self.fail(xhr);
        });
    };

    SeoAuditBatch.prototype.step = function () {
        var self = this;
        if (this.cancelled || this.remaining < 1) {
            this.finish();
            return;
        }
        this.call('process').done(function (response) {
            var processed = parseInt(response.processed, 10) || 0;
            self.remaining = parseInt(response.remaining, 10) || 0;
            self.done += processed;
            // Seiten, die während des Laufs neu vorgemerkt werden (Speichern), vergrößern die Menge.
            self.total = Math.max(self.total, self.done + self.remaining);
            self.render();
            if (processed === 0 && self.remaining > 0) {
                // Es geht nichts voran: nicht endlos weiterfragen.
                self.stalled = true;
                self.cancelled = true;
            }
            self.step();
        }).fail(function (xhr) {
            self.fail(xhr);
        });
    };

    SeoAuditBatch.prototype.finish = function () {
        this.$root.attr('data-queued', String(this.remaining));
        this.setRunning(false);
        this.$resume.text(this.text('resume').replace('{0}', String(this.remaining)));
        if (this.remaining > 0) {
            this.say(this.stalled ? 'stalled' : 'cancelled', this.remaining);
            this.$resume.trigger('focus');
        } else {
            this.say('done');
            this.$start.trigger('focus');
        }
        this.$reload.prop('hidden', false);
    };

    SeoAuditBatch.prototype.fail = function (xhr) {
        var message = '';
        if (xhr && xhr.responseJSON && typeof xhr.responseJSON.error === 'string') {
            message = xhr.responseJSON.error;
        }
        var template = xhr && xhr.status === 0 ? this.text('failed-network') : this.text('failed');
        this.finish();
        this.$status.text((template.replace('{0}', String(xhr ? xhr.status : '')) + ' ' + message).trim());
    };

    /**
     * Einrichtungs-Checkliste (Übersicht und Einstellungen) und Warnkasten: Testabrufe nacheinander holen,
     * Auswahl ausführen, Meldungen ab- und anschalten. Vor der Einrichtung startet danach der Komplettlauf.
     */
    function SeoAuditSetup($root) {
        this.$root = $root;
        this.$form = $root.find('form');
        this.$list = $root.find('.seo-audit-setup__list');
        this.$status = $root.find('.seo-audit-setup__status');
        this.run = $root.attr('data-seo-audit-setup') === 'run';
        this.busy = false;
        this.serverProbed = false;
        var self = this;
        this.$form.on('submit', function (event) {
            event.preventDefault();
            self.apply();
        });
        $root.on('click', '[data-setup-action]', function () {
            var $button = $(this);
            if ($button.attr('data-setup-action') === 'skip') {
                self.skip();
            } else {
                self.toggle($button);
            }
        });
        $root.on('change', 'input[name="protected"]', function () {
            self.categories($(this).val() === 'yes');
        });
        if (this.$list.find('[data-probe]').length) {
            this.probe().then(function () {
                // Ergebnis für Screenreader; eine inzwischen begonnene Einrichtung hat Vorrang.
                if (!self.busy && self.$status.text() === '') {
                    self.$status.text(self.text(self.$list.find('[data-setup-row="site"], [data-setup-row="server"]').has('.seo-audit-sym--red').length ? 'probed-problem' : 'probed-ok'));
                }
            });
        }
    }

    SeoAuditSetup.prototype.text = function (name) {
        return this.$root.attr('data-text-' + name) || '';
    };

    SeoAuditSetup.prototype.call = function (data) {
        var params;
        try {
            params = JSON.parse(this.$root.attr('data-params') || '{}');
        } catch (e) {
            params = {};
        }

        return $.ajax({
            url: this.$root.attr('data-url'),
            method: 'POST',
            data: $.param(params) + '&' + data,
            dataType: 'json'
        });
    };

    SeoAuditSetup.prototype.message = function (xhr) {
        return (xhr && xhr.responseJSON && typeof xhr.responseJSON.error === 'string' ? xhr.responseJSON.error : '') || this.text('failed');
    };

    SeoAuditSetup.prototype.fail = function (xhr) {
        this.setBusy(false);
        this.$status.text(this.message(xhr));
    };

    SeoAuditSetup.prototype.setBusy = function (busy) {
        this.busy = busy;
        // aria-disabled statt disabled: Der Knopf behält den Fokus.
        this.$form.find('.seo-audit-setup__actions button').attr('aria-disabled', busy ? 'true' : null);
    };

    /** Kategorienauswahl nur zeigen und verlangen, wenn es geschützte Bereiche gibt. */
    SeoAuditSetup.prototype.categories = function (show) {
        this.$root.find('.seo-audit-setup__categories').prop('hidden', !show).find('select').prop('required', show);
    };

    /** Ersetzt Zeilen und hält den Fokus, wenn er darin lag. */
    SeoAuditSetup.prototype.replace = function ($row, html) {
        var focused = $row.length && $.contains($row[0], document.activeElement);
        var $new = $(html);
        $row.replaceWith($new);
        // Zugangsdaten und SSL-Schalter gelten für alle Domains: nur einmal zeigen, sonst gewinnt das letzte, leere Feld.
        this.$list.find('[data-setup-shared="credentials"]').slice(1).remove();
        this.$list.find('[data-setup-shared="ssl"]').slice(1).remove();
        if (focused) {
            $new.first().trigger('focus');
        }

        return $new;
    };

    /** Holt die offenen Testabrufe nacheinander; das Versprechen ist erfüllt, wenn keiner mehr aussteht. */
    SeoAuditSetup.prototype.probe = function () {
        var self = this;
        var $row = this.$list.find('[data-probe]').first();
        if (!$row.length) {
            return $.Deferred().resolve().promise();
        }
        $row.removeAttr('data-probe');
        var server = $row.attr('data-setup-row') === 'server';
        this.serverProbed = this.serverProbed || server;
        var data = server ? { server: 1 } : { site: $row.attr('data-site') };
        var next = function () { return self.probe(); };

        return this.call($.param($.extend({ action: 'probe' }, data))).then(function (response) {
            // Die Zeile kann inzwischen durch eine neue Liste ersetzt sein.
            if ($.contains(document.documentElement, $row[0])) {
                self.replace($row, response.html);
            }
        }, function (xhr) {
            // Nur diese Zeile ist gescheitert. Eine laufende Einrichtung und ihre Sperre bleiben unberührt.
            $row.find('p').first().text((server ? '' : $row.attr('data-site') + ': ') + self.message(xhr));

            return $.Deferred().resolve();
        }).then(next);
    };

    SeoAuditSetup.prototype.apply = function () {
        var self = this;
        if (this.busy) {
            return;
        }
        var sent = this.$form.serializeArray();
        this.setBusy(true);
        this.$status.text(this.text('working'));
        this.call(this.$form.serialize() + '&action=apply' + (this.run ? '&run=1' : '')).done(function (response) {
            self.setBusy(false);
            self.syncSettings(sent, response.reachable);
            if (!response.reachable) {
                self.$status.text(self.text('not-reachable'));
                // Nur die Testabrufe wiederholen: Die Auswahl in den anderen Zeilen bleibt stehen.
                self.$list.find('[data-setup-row="site"]' + (self.serverProbed ? ', [data-setup-row="server"]' : '')).attr('data-probe', '1');
                self.probe().then(function () { self.focusProblem(); });

                return;
            }
            var focused = $.contains(self.$list[0], document.activeElement);
            self.$list.html(response.rows);
            if (focused && !self.run) {
                self.$form.find('.seo-audit-setup__actions button').first().trigger('focus');
            }
            self.$status.text(self.text(response.partly ? 'partly' : (self.run ? 'done-run' : 'done')));
            if (self.run) {
                // Ohne Knopf hätten die übrigen Häkchen keine Wirkung; alles Weitere geht in den Einstellungen.
                self.$form.find('.seo-audit-setup__actions').prop('hidden', true);
                self.$list.find('.checkbox').remove();
                self.startBatch();
            }
            self.probe();
        }).fail(function (xhr) {
            self.fail(xhr);
        });
    };

    /**
     * Zieht Gespeichertes in das Einstellungsformular darunter nach. Sonst schriebe dessen nächstes Speichern die alten
     * Werte zurück. Zugangsdaten und SSL-Schalter sind auch dann gespeichert, wenn keine Website erreichbar war.
     */
    SeoAuditSetup.prototype.syncSettings = function (sent, reachable) {
        var $settings = $('form.seo-audit-settings').first();
        var values = {};
        if (!$settings.length) {
            return;
        }
        sent.forEach(function (field) {
            (values[field.name] = values[field.name] || []).push(field.value);
        });
        if (values.basic_auth_user) {
            $settings.find('input[name="basic_auth_user"]').val(values.basic_auth_user[0]);
        }
        if (values.ssl_offered) {
            $settings.find('input[name="ssl_skip"]').prop('checked', !!values.ssl_skip);
        }
        if (reachable && values.protected) {
            $settings.find('select[name="restricted_categories[]"]').val(values.protected[0] === 'yes' ? values['categories[]'] || [] : []);
        }
    };

    /** Fokus auf das erste Feld der ersten Zeile mit Problem, sonst auf die Zeile. */
    SeoAuditSetup.prototype.focusProblem = function () {
        var $row = this.$list.find('[data-setup-row="site"]').has('.seo-audit-sym--red').first();
        var $field = $row.find('input:not([type="hidden"])').first();
        ($field.length ? $field : $row).trigger('focus');
    };

    SeoAuditSetup.prototype.startBatch = function () {
        var $wrap = this.$root.siblings('.seo-audit-setup-batch').prop('hidden', false);
        var batch = $wrap.find('[data-seo-audit-batch]').data('seoAuditBatch');
        if (batch) {
            batch.run(true);
        }
    };

    SeoAuditSetup.prototype.skip = function () {
        var self = this;
        if (this.busy) {
            return;
        }
        this.setBusy(true);
        this.call('action=skip').done(function () {
            window.location.href = self.$root.attr('data-url');
        }).fail(function (xhr) {
            self.fail(xhr);
        });
    };

    /** „Nicht mehr melden“ und „Wieder melden“. Im Warnkasten verschwindet der Punkt, in der Liste ändert sich die Zeile. */
    SeoAuditSetup.prototype.toggle = function ($button) {
        var self = this;
        if (this.busy) {
            return;
        }
        this.busy = true;
        this.call($.param({ action: $button.attr('data-setup-action'), key: $button.attr('data-key') })).done(function (response) {
            var $row = $button.closest('[data-setup-row]');
            self.busy = false;
            if (self.$list.length) {
                self.replace($row, response.html);

                return;
            }
            $row.remove();
            if (self.$root.find('[data-setup-row]').length) {
                self.$root.trigger('focus');
            } else {
                // Der Kasten verschwindet: weiter mit dem Bereich darunter, sonst ginge der Fokus verloren.
                // Seine Überschrift hat einen Namen, der Bereich selbst nicht immer.
                var $next = self.$root.next();
                var $title = $next.find('h2').first();
                self.$root.remove();
                ($title.length ? $title : $next).attr('tabindex', '-1').trigger('focus');
            }
        }).fail(function (xhr) {
            self.fail(xhr);
        });
    };

    $(document).on('rex:ready', function (event, container) {
        // Schon gebundene Panels nach einem Speichern per PJAX abgleichen (vor dem Binden neuer).
        var $known = $('[data-seo-audit].is-bound');
        $(container || document).find('[data-seo-audit]').addBack('[data-seo-audit]').not('.is-bound').each(function () {
            var $root = $(this);
            $root.addClass('is-bound');
            $root.data('seoAudit', new SeoAudit($root));
        });
        $known.each(function () {
            var panel = $(this).data('seoAudit');
            if (panel) {
                panel.checkCopyTargets();
                panel.refreshIfStale();
            }
        });
        $(container || document).find('[data-seo-audit-batch]').addBack('[data-seo-audit-batch]').not('.is-bound').each(function () {
            var $root = $(this);
            $root.addClass('is-bound');
            $root.data('seoAuditBatch', new SeoAuditBatch($root));
            if ($root.attr('data-focus-start') === '1') {
                // ?start=1: nur den Knopf fokussieren und die Adresse bereinigen; gestartet wird per Klick.
                $root.attr('data-focus-start', '0');
                try {
                    var url = new URL(window.location.href);
                    url.searchParams.delete('start');
                    window.history.replaceState(window.history.state, '', url.toString());
                } catch (e) { /* ältere Browser: Adresse bleibt */ }
                $root.find('[data-seo-audit-batch-action="start"]').trigger('focus');
            }
        });
        // Nach dem Komplettlauf binden: Die Einrichtung startet ihn.
        $(container || document).find('[data-seo-audit-setup]').addBack('[data-seo-audit-setup]').not('.is-bound').each(function () {
            $(this).addClass('is-bound');
            new SeoAuditSetup($(this));
        });
    });
}(jQuery));

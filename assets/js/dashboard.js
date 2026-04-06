/**
 * Quake Dashboard Frontend
 *
 * Handles auto-refresh, sorting, and loading states.
 *
 * @package Quake_Dashboard
 */

/* global jQuery, quakeDashboard */

(function ($) {
	'use strict';

	var dashboard = {
		refreshTimer: null,
		sortDirection: {},

		/**
		 * Initializes the dashboard.
		 */
		init: function () {
			this.$container = $('#quake-dashboard');
			this.$content = $('#quake-content');
			this.$loading = $('#quake-loading');
			this.$refreshBtn = $('#quake-refresh-btn');
			this.$lastUpdated = $('#quake-last-updated');

			if (!this.$container.length) {
				return;
			}

			this.bindEvents();
			this.startAutoRefresh();
		},

		/**
		 * Binds DOM events.
		 */
		bindEvents: function () {
			var self = this;

			this.$refreshBtn.on('click', function () {
				self.refresh();
			});

			this.$container.on('click', '.quake-dashboard__th--sortable', function () {
				self.sort($(this).data('sort'));
			});
		},

		/**
		 * Starts the auto-refresh interval.
		 */
		startAutoRefresh: function () {
			var self = this;
			var interval = quakeDashboard.refreshInterval || 300000;

			if (this.refreshTimer) {
				clearInterval(this.refreshTimer);
			}

			this.refreshTimer = setInterval(function () {
				self.refresh();
			}, interval);
		},

		/**
		 * Refreshes the dashboard data via AJAX.
		 */
		refresh: function () {
			var self = this;

			this.setLoading(true);

			$.ajax({
				url: quakeDashboard.ajaxUrl,
				type: 'POST',
				data: {
					action: 'quake_dashboard_refresh',
					nonce: quakeDashboard.nonce,
				},
				success: function (response) {
					if (response.success && response.data && response.data.html) {
						var $newContent = $(response.data.html);
						self.$container.replaceWith($newContent);

						// Reinitialize with the new DOM.
						self.init();
					}
				},
				error: function () {
					self.showError(quakeDashboard.i18n.error);
				},
				complete: function () {
					self.setLoading(false);
				},
			});
		},

		/**
		 * Toggles the loading state.
		 *
		 * @param {boolean} isLoading Whether the dashboard is loading.
		 */
		setLoading: function (isLoading) {
			if (isLoading) {
				this.$refreshBtn.addClass('is-refreshing');
				this.$loading.show();
				this.$content.css('opacity', '0.5');
			} else {
				this.$refreshBtn.removeClass('is-refreshing');
				this.$loading.hide();
				this.$content.css('opacity', '1');
			}
		},

		/**
		 * Sorts the table by the given column.
		 *
		 * @param {string} column The column to sort by (magnitude or time).
		 */
		sort: function (column) {
			var $tbody = this.$container.find('.quake-dashboard__table tbody');
			var $rows = $tbody.find('.quake-dashboard__row');

			if (!$rows.length) {
				return;
			}

			// Toggle sort direction.
			this.sortDirection[column] = !this.sortDirection[column];
			var ascending = this.sortDirection[column];

			var sorted = $rows.toArray().sort(function (a, b) {
				var aVal = parseFloat($(a).data(column));
				var bVal = parseFloat($(b).data(column));

				if (isNaN(aVal)) aVal = 0;
				if (isNaN(bVal)) bVal = 0;

				return ascending ? aVal - bVal : bVal - aVal;
			});

			$tbody.empty().append(sorted);

			// Update sort indicators.
			this.$container.find('.quake-dashboard__th--sortable').each(function () {
				var $icon = $(this).find('.quake-dashboard__sort-icon');
				if ($(this).data('sort') === column) {
					$icon.html(ascending ? '&#9650;' : '&#9660;');
					$icon.css('opacity', '1');
				} else {
					$icon.html('&#8597;');
					$icon.css('opacity', '0.5');
				}
			});
		},

		/**
		 * Displays an error message.
		 *
		 * @param {string} message The error message.
		 */
		showError: function (message) {
			this.$content.html(
				'<div class="quake-dashboard__notice quake-dashboard__notice--error"><p>' +
					$('<span>').text(message).html() +
					'</p></div>'
			);
		},
	};

	$(document).ready(function () {
		dashboard.init();
	});
})(jQuery);

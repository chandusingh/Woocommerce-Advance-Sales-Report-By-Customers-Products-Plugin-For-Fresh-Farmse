/* Advance Sales Report – admin UI */
(function ($) {
	'use strict';
	function toggleDateFields() {
		var range = $('#wcscr-range').val();
		$('.wcscr-dep').each(function () {
			var show = String($(this).data('show')).split(' ');
			$(this).toggle(show.indexOf(range) !== -1);
		});
	}
	$(function () {
		$('#wcscr-range').on('change', toggleDateFields);
		toggleDateFields();
		$(document.body).trigger('wc-enhanced-select-init');

		// Show a busy state on "View report" only; downloads don't reload the page.
		$('.wcscr-filters').on('submit', function (e) {
			var btn = e.originalEvent && e.originalEvent.submitter;
			if (!btn || btn.name !== 'wcscr_export') {
				$(this).addClass('is-loading');
			}
		});
	});
})(jQuery);

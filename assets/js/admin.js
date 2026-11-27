(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var copyBtn = document.getElementById('wpfh-llm-copy-preview');
		var previewBox = document.getElementById('wpfh-llm-preview-box');

		if (copyBtn && previewBox) {
			copyBtn.addEventListener('click', function () {
				var text = previewBox.textContent || '';
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(function () {
						var orig = copyBtn.textContent;
						copyBtn.textContent = 'Copied!';
						window.setTimeout(function () {
							copyBtn.textContent = orig;
						}, 1500);
					});
				}
			});
		}

		var resetForm = document.getElementById('wpfh-llm-reset-hits-form');
		if (resetForm) {
			resetForm.addEventListener('submit', function (event) {
				if (!window.confirm('Reset all recorded AI crawler hit counts?')) {
					event.preventDefault();
				}
			});
		}
	});
})();

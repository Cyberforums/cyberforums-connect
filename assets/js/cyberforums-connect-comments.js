(function () {
	'use strict';

	function isHttpsUrl(url) {
		return typeof url === 'string' && url.indexOf('https://') === 0;
	}

	function initDiscourseEmbed(section) {
		var forum = section.getAttribute('data-cf-forum') || '';
		var embedUrl = section.getAttribute('data-cf-embed-url') || '';
		if (!isHttpsUrl(forum) || !embedUrl) {
			return;
		}

		window.DiscourseEmbed = {
			discourseUrl: forum.replace(/\/+$/, '') + '/',
			discourseEmbedUrl: embedUrl
		};

		var script = document.createElement('script');
		script.type = 'text/javascript';
		script.async = true;
		script.src = window.DiscourseEmbed.discourseUrl + 'javascripts/embed.js';
		(document.head || document.body).appendChild(script);
	}

	function initProductComments(section) {
		var service = section.getAttribute('data-cf-service') || '';
		if (!isHttpsUrl(service)) {
			return;
		}

		if (document.querySelector('script[data-cf-product-comments-sdk="1"]')) {
			return;
		}

		var script = document.createElement('script');
		script.type = 'text/javascript';
		script.async = true;
		script.setAttribute('data-cf-product-comments-sdk', '1');
		script.src = service.replace(/\/+$/, '') + '/embed.js';
		(document.head || document.body).appendChild(script);
	}

	function boot() {
		var sections = document.querySelectorAll('.cf-connect-comments[data-cf-mode]');
		for (var i = 0; i < sections.length; i++) {
			var mode = sections[i].getAttribute('data-cf-mode');
			if (mode === 'discourse_embed') {
				initDiscourseEmbed(sections[i]);
			} else if (mode === 'product_comments') {
				initProductComments(sections[i]);
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();

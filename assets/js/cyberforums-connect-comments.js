(function () {
	'use strict';

	function isHttpsUrl(url) {
		if (typeof url !== 'string' || url.indexOf('https://') !== 0) {
			return false;
		}
		try {
			var parsed = new URL(url);
			return parsed.protocol === 'https:' && !parsed.username && !parsed.password && !!parsed.hostname;
		} catch (e) {
			return false;
		}
	}

	function isHttpOrHttpsUrl(url) {
		if (typeof url !== 'string' || !/^https?:\/\//i.test(url)) {
			return false;
		}
		try {
			var parsed = new URL(url);
			return (parsed.protocol === 'https:' || parsed.protocol === 'http:') && !parsed.username && !parsed.password && !!parsed.hostname;
		} catch (e) {
			return false;
		}
	}

	function getTrustedContainer(config) {
		if (!config || typeof config.containerId !== 'string' || !config.containerId) {
			return null;
		}
		var el = document.getElementById(config.containerId);
		if (!el || !el.classList || !el.classList.contains('cf-connect-comments')) {
			return null;
		}
		return el;
	}

	function initDiscourseEmbed(config, container) {
		var forum = config.forumUrl || '';
		var embedUrl = config.embedUrl || '';
		if (!isHttpsUrl(forum) || !isHttpOrHttpsUrl(embedUrl)) {
			return;
		}
		if (!container.querySelector('#discourse-comments')) {
			return;
		}
		if (document.querySelector('script[data-cf-discourse-embed-sdk="1"]')) {
			return;
		}

		var embedConfig = {
			discourseUrl: forum.replace(/\/+$/, '') + '/',
			discourseEmbedUrl: embedUrl
		};

		var rawCategoryId = (section.getAttribute('data-cf-category-id') || '').trim();
		if (/^\d+$/.test(rawCategoryId)) {
			var categoryId = parseInt(rawCategoryId, 10);
			if (categoryId > 0) {
				embedConfig.categoryId = categoryId;
			}
		}

		window.DiscourseEmbed = embedConfig;

		var script = document.createElement('script');
		script.type = 'text/javascript';
		script.async = true;
		script.setAttribute('data-cf-discourse-embed-sdk', '1');
		script.src = window.DiscourseEmbed.discourseUrl + 'javascripts/embed.js';
		(document.head || document.body).appendChild(script);
	}

	function initProductComments(config, container) {
		var service = config.serviceUrl || '';
		if (!isHttpsUrl(service)) {
			return;
		}
		if (!container.querySelector('[data-cf-comments-target="1"]')) {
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
		var config = window.cfConnectCommentsConfig;
		if (!config || typeof config !== 'object') {
			return;
		}
		var container = getTrustedContainer(config);
		if (!container) {
			return;
		}
		if (config.mode === 'discourse_embed') {
			initDiscourseEmbed(config, container);
		} else if (config.mode === 'product_comments') {
			initProductComments(config, container);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();

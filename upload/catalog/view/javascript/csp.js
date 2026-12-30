// Content Security Policy
(function() {
	var nonce = document.currentScript ? document.currentScript.nonce || document.currentScript.getAttribute('nonce') : '';

	if (!nonce) {
		return;
	}

	// The server renames the event handlers in the templates: onclick="..." is now data-csp-[nonce]-onclick="..."
	var prefix = 'data-csp-' + nonce;
	var handlers = {};
	var done = new WeakSet();

	function run(code) {
		var script = document.createElement('script');

		script.setAttribute('nonce', nonce);
		script.text = code;

		document.head.appendChild(script);
		document.head.removeChild(script);

		return script;
	}

	function getHandler(code, element) {
		var key = '$' + code;

		if (!(key in handlers)) {
			// The names in an event handler are first looked up in the element, its form and the document
			handlers[key] = run('document.currentScript.handler = function() { with (document) { with (this.form || {}) { with (this) { return function(event) {' + code + '\n}; } } } };').handler;
		}

		return handlers[key] ? handlers[key].call(element) : null;
	}

	function addHandlers() {
		var elements = document.querySelectorAll('[' + prefix + ']');

		for (var i = 0; i < elements.length; i++) {
			// The attributes are not removed, so a copy of the element gets the handlers too
			if (done.has(elements[i])) {
				continue;
			}

			done.add(elements[i]);

			var attributes = elements[i].attributes;

			for (var j = 0; j < attributes.length; j++) {
				if (attributes[j].name.indexOf(prefix + '-') == 0) {
					elements[i][attributes[j].name.substr(prefix.length + 1)] = getHandler(attributes[j].value, elements[i]);
				}
			}
		}
	}

	new MutationObserver(addHandlers).observe(document, {childList: true, subtree: true});

	// The browser trusts all scripts that jQuery runs, so turn off the scripts without the nonce before jQuery finds them
	function filter(html) {
		return html.replace(/<script(?=[\s\/>])( nonce="\w*")?/gi, function(tag, attribute) {
			if (attribute == ' nonce="' + nonce + '"') {
				return tag;
			}

			console.warn('Content Security Policy: A script in HTML that was added with jQuery has no nonce.');

			// An event handler only works if the policy is not enforced
			var element = document.createElement('div');

			element.setAttribute('onclick', 'this.allowed = true;');
			element.click();

			return element.allowed ? tag : '<script type="text/plain"' + (attribute || '');
		});
	}

	function extend($) {
		// The scripts in HTML that is loaded later need the nonce of this page
		if ($.ajaxPrefilter) {
			$.ajaxPrefilter(function(options, original, xhr) {
				if (!options.crossDomain) {
					xhr.setRequestHeader('X-CSP-Nonce', nonce);
				}
			});
		}

		if ($.htmlPrefilter) {
			var prefilter = $.htmlPrefilter;

			$.htmlPrefilter = function(html) {
				return prefilter.call(this, filter(html));
			};
		} else {
			// Before jQuery 1.12 and 2.2
			var buildFragment = $.buildFragment;

			$.buildFragment = function(elements) {
				arguments[0] = $.map(elements, function(element) {
					return typeof element == 'string' ? filter(element) : [element];
				});

				return buildFragment.apply(this, arguments);
			};
		}

		// jQuery 1 and 2 have other ways to run a script, and not all of them add the nonce
		if (parseInt($.fn.jquery) < 3) {
			$.globalEval = function(code) {
				if (code && $.trim(code)) {
					run(code);
				}
			};
		}

		// The handlers have to be there before a script triggers an event in HTML that it has just added
		var trigger = $.event.trigger;

		$.event.trigger = function() {
			addHandlers();

			return trigger.apply(this, arguments);
		};
	}

	// A page can load jQuery more than once
	var jquery;

	Object.defineProperty(window, 'jQuery', {
		configurable: true,
		enumerable: true,
		get: function() {
			return jquery;
		},
		set: function(value) {
			if (value && value.event && value != jquery) {
				extend(value);
			}

			jquery = value;
		}
	});
})();

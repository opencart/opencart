// Content Security Policy
+function() {
    var nonce = document.currentScript ? document.currentScript.nonce : '';

    if (!nonce) {
        return;
    }

    // The server renames the event handlers in the templates: onclick="..." is now data-csp-[nonce]-onclick="..."
    var prefix = 'data-csp-' + nonce;
    var handlers = {};
    var done = new WeakSet();

    var getHandler = function(code, element) {
        var key = '$' + code;

        if (!(key in handlers)) {
            var script = document.createElement('script');

            // The names in an event handler are first looked up in the element, its form and the document
            script.nonce = nonce;
            script.text = 'document.currentScript.handler = function() { with (document) { with (this.form || {}) { with (this) { return function(event) {' + code + '\n}; } } } };';

            document.head.appendChild(script).remove();

            handlers[key] = script.handler;
        }

        return handlers[key] ? handlers[key].call(element) : null;
    };

    var addHandlers = function() {
        document.querySelectorAll('[' + prefix + ']').forEach(function(element) {
            // The attributes are not removed, so a copy of the element gets the handlers too
            if (done.has(element)) {
                return;
            }

            done.add(element);

            for (var attribute of element.attributes) {
                if (attribute.name.startsWith(prefix + '-')) {
                    element[attribute.name.slice(prefix.length + 1)] = getHandler(attribute.value, element);
                }
            }
        });
    };

    new MutationObserver(addHandlers).observe(document, {childList: true, subtree: true});

    var extend = function($) {
        // The scripts in HTML that is loaded later need the nonce of this page
        $.ajaxPrefilter(function(options, original, xhr) {
            if (!options.crossDomain) {
                xhr.setRequestHeader('X-CSP-Nonce', nonce);
            }
        });

        // The browser trusts all scripts that jQuery runs, so turn off the scripts without the nonce before jQuery finds them
        $.htmlPrefilter = function(html) {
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
        };

        // The handlers have to be there before a script triggers an event in HTML that it has just added
        var trigger = $.event.trigger;

        $.event.trigger = function() {
            addHandlers();

            return trigger.apply(this, arguments);
        };
    };

    // This is loaded before jQuery, and a page can load jQuery more than once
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
}();

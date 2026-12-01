/**
 * This is a description of the MyClass constructor function.
 *
 * @class
 * @classdesc This is a description of the MyClass class.
 */
export default class Ajax {
    static #instance = null;

    /**
     * This function can prefix/suffix your string.
     *
     * @example
     *
     * let ajax = new Ajax();
     *
     * ajax.request({
     *   url: 'index.php?route=account/login',
     *   type: 'GET',
     *   headers: {},
     *   body: new FormData({}),
     *   beforeSend: (e) => {
     *      this.$button.state = 'loading';
     *   },
     *   onComplete: (json) => {
     *      this.$button.state = '';
     *   },
     *   onSuccess: (json) => {
     *
     *   },
     *   onError: (e) => {
     *
     *   }
     * });
     */
	async request(url, option = {}) {
		if (!url) {
			throw new Error('URL is required');
		};			
		
		url = url.startsWith('http') ? url : `${document.baseURI}${url}`;

        // Default Config
		let config = {
            method: (option.method || 'GET').toUpperCase(),
            ...option
        };

        if (typeof option.handleSend === 'function') option.handleSend(config); // you can modify config here

        // Try to parse JSON (even on error responses)
        let result;

        try {
            let response = await fetch(url, config);

            let response_type = response.headers.get('content-type');

            if (response_type && response_type.includes('application/json')) {
                let data = await response.json();

                if (!Array.isArray(data)) {
                    result = new Map(Object.entries(data));
                } else {
                    result = data;
                }
            } else {
                result = await response.text();
            }

            if (!response.ok) {
                let error = new Error(result.message || `HTTP ${response.status}`);

                error.status = response.status;
                error.data = result;

                throw error;
            }

            // ----- onSuccess -----
            if (typeof option.handleSuccess === 'function') option.handleSuccess(result, response);
        } catch (e) {
            // ----- onError -----
            if (typeof option.handleError === 'function') option.handleError(e);

            throw e;
        } finally {
            // ----- onComplete -----
            if (typeof option.handleComplete === 'function') option.handleComplete();
        }

        return result;
    }

    /**
     * Sends a GET request, appending `data` to the URL as a query string.
     * @param {object} option
     * @param {string} option.url
     * @param {object} [option.data] - key/value pairs serialized into the query string
     * @param {object} [option.options] - extra request options, same shape as `request()`
     * @return {Promise<*>} resolves with the parsed response body
     */
    get(url, option = {}) {
        return this.request(url, {
            method: 'GET',
            ...option
        });
    }

    post(url, option = {}) {
        return this.request(url, {
            method: 'POST',
            body: option.data,
            ...option
        });
    }

    put(url, option = {}) {
		return this.request(url, {
            method: 'PUT',
            body: option.data,	
            ...option
        });
    }

    patch(url, option = {}) {
        return this.request(url, {
            method: 'PATCH',
            body: option.data,
            ...option
        });
    }

    delete(url, option = {}) {
        return this.request(url, {
            method: 'DELETE',
            body: option.data,
            ...option
        });
    }

    static getInstance() {
        if (!Ajax.#instance) {
            Ajax.#instance = new Ajax();
        }

        return Ajax.#instance;
    }
}

const ajax = Ajax.getInstance();

export { ajax };
import { WebComponent } from '../index.js';
import { ajax, loader, customer, local } from '../index.js';

// Config
const config = await loader.config('default');

// Language
const language = await loader.language('account/authorize_unlock');

export default class AuthorizeUnlock extends WebComponent {
	static formAssociated = true;
	#token = '';

    async render() {
        if (customer.isLogged()) return;

        return loader.template('account/authorize_unlock', [ language ]);
    }

    async handleConnect() {
        let json = await ajax.get('action.php?route=information/contact.token&language=' + local.get('language'));

        if (json.token) {
            this.#token = json.token;
		}
    }

    async handleSubmit(e) {
        e.preventDefault();

        if (customer.isLogged()) return;

		await ajax.post('action.php?route=account/authorize.send&language=' + local.get('language') + '&authorize_token=' + this.#token, {
			data: new FormData(this.form),
			handleSend: () => {
                this.submitter.state.submitting = true;
            },
			handleComplete: () => {
				this.submitter.state.submitting = false;
            },
            handleSuccess: (json) => {
                if (json.redirect) {
                    location = json.redirect;
                }

                if (json.error) {
                    this.form.state.error = json.error;
                }

                if (json.success) {
                   this.form.state.success = json.success;
                }
            },
            handleError: (xhr, ajaxOptions, thrownError) => {
                console.log(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
            }
        });
	}
}

customElements.define('authorize-unlock', AuthorizeUnlock);
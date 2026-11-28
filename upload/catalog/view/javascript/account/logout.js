import { WebComponent } from '../index.js';
import { loader, ajax, cart, customer, local } from '../index.js';

// Language
const language = await loader.language('account/login');

export default class AccountLogout extends WebComponent {
	static formAssociated = true;

    async render() {
        return loader.template('account/logout', [ language ]);
    }

    async handleConnect(e) {
        e.preventDefault();

		await ajax.get({
			url: 'action.php?route=account/logout&language=' + local.get('language'),
            handleSuccess: (json) => {
                if (json.has('error')) {
                    this.form.setError(json.get('error'));
                }

                // Display success message
                if (json.has('success')) {
                    this.form.setSuccess(json.get('success'));

					this.global.get('header').update();
					this.global.get('content').update();
					this.global.get('footer').update();
                }
            },
            handleError: (e) => {
                console.log('onError', e);
            }
        });
	}
}

customElements.define('account-logout', AccountLogout);
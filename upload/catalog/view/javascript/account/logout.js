import { WebComponent } from '../index.js';
import { loader, ajax, cart, customer, local } from '../index.js';

// Language
const language = await loader.language('account/logout');

export default class AccountLogout extends WebComponent {
	static formAssociated = true;

    async render() {
        return loader.template('account/logout', [ language ]);
    }

	async handleConnect() {
		console.log('handleConnect called');
		
		customer.logout();

		await ajax.get({
			url: 'action.php?route=account/logout&language=' + local.get('language'),
            handleSuccess: (json) => {
                if (json.has('error')) {
                    this.form.setError(json.get('error'));
                }

                // Display success message
                if (json.has('success')) {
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
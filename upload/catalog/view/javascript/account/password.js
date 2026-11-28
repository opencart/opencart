import { WebComponent } from '../index.js';
import { loader, ajax, customer, local } from '../index.js';

// Language
const language = await loader.language('account/password');

export default class AccountPassword extends WebComponent {
    async render() {
        if (!customer.isLogged()) return;

        return loader.template('account/password', [ language ]);
    }
	
    async handleSubmit(e) {
        e.preventDefault();

        if (!customer.isLogged()) return;

		await ajax.post({
			url: 'action.php?route=account/password&language=' + local.get('language') + '&customer_token=' + customer.getToken(),
			data: this.form.getData(),
			handleSend: () => {
                this.form.submitting = true;
            },
			handleComplete: () => {
                this.form.submitting = false;
            },
			handleSuccess: (json) => {
				console.log('onSuccess', json);

				if (json.has('error')) {
					this.form.setError(json.get('error'));
                }

                // Display success message
                if (json.has('success')) {
                    this.form.setSuccess(json.get('success'));
                }
            },
            handleError: (e) => {
                console.log('onError', e);
            }
        });
    }
}

customElements.define('account-password', AccountPassword);
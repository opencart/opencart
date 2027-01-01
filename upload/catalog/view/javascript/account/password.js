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

		await ajax.post('action.php?route=account/password&language=' + local.get('language') + '&customer_token=' + customer.getToken(), {
			data: new FormData(this.form),
			handleSend: () => {
                this.submitter.state.submitting = true;
            },
			handleComplete: () => {
				this.submitter.state.submitting = false;
            },
			handleSuccess: (json) => {
				console.log('onSuccess', json);

				if (json.error) {
					this.form.state.error = json.error;
                }

                // Display success message
                if (json.success) {
                    this.form.state.success = json.success;
                }
            },
            handleError: (e) => {
                console.log('onError', e);
            }
        });
    }
}

customElements.define('account-password', AccountPassword);
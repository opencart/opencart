import { WebComponent } from '../index.js';
import { loader, ajax, customer, local } from '../index.js';

// Language
const language = await loader.language('account/newsletter');

export default class AccountNewsletter extends WebComponent {
    async render() {
        if (!customer.isLogged()) return;

        let data = new Map();

        data.set('newsletter', customer.getNewsletter());

        return loader.template('account/newsletter', [ data, language ]);
	}
	
    async handleSubmit(e) {
        e.preventDefault();

        if (!customer.isLogged()) return;

		await ajax.post('action.php?route=account/newsletter&language=' + local.get('language') + '&customer_token=' + customer.getToken(), { 
			data: new FormData(this.form),
			handleSend: () => {
                this.submitter.state.submitting = true;
            },
			handleComplete: () => {
				this.submitter.state.submitting = false;
            },
			handleSuccess: (json) => {
				console.log('onSuccess', json);
								
                // Display error messages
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

customElements.define('account-newsletter', AccountNewsletter);
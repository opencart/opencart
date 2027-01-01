import { WebComponent } from '../index.js';
import { loader, ajax, customer, local } from '../index.js';

// Config
const config = await loader.config('default');

// Language
const language = await loader.language('account/edit');

export default class AccountEdit extends WebComponent {
    async render() {
        if (!customer.isLogged()) return;

        let data = new Map();

        data.set('firstname', customer.getFirstName());
        data.set('lastname', customer.getLastName());
        data.set('email', customer.getEmail());
        data.set('telephone', customer.getTelephone());

        return loader.template('account/edit', [ data, language, config ]);
    }

    async handleSubmit(e) {
        e.preventDefault();

        if (!customer.isLogged()) return;

		await ajax.post('action.php?route=account/edit&language=' + local.get('language') + '&customer_token=' + customer.getToken(), {
			data: new FormData(this.form),
			handleSend: () => {
                this.submitter.state.submitting = true;
            },
			handleComplete: () => {
				this.submitter.state.submitting = false;
            },
			handleSuccess: (json) => {
				console.log(json)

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

customElements.define('account-edit', AccountEdit);
import { WebComponent } from '../index.js';
import { loader, ajax, local } from '../index.js';

// Language
const language = await loader.language('account/payment_method');

export default class AccountPayment extends WebComponent {
    render() {
        let data = new Map();

        return loader.template('account/payment_method', [ data, language ]);
    }

   async handleSubmit(e) {
        e.preventDefault();

		await ajax.post('action.php?route=account/returns.save&language=' + local.get('language') + '&token=' + this.#token, {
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

customElements.define('account-payment', AccountPayment);
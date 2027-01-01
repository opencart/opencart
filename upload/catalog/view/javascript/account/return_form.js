import { WebComponent } from '../index.js';
import { loader, ajax, customer, local } from '../index.js';

// Config
const config = await loader.config('default');

// Language
const language = await loader.language('account/returns');

export default class ReturnForm extends WebComponent {
	static formAssociated = true;
	#token = '';
	
    async render() {
        //if (!customer.isLogged()) return;

		let data = new Map();

		data.set('success', !customer.isLogged());

        return loader.template('account/return_form', [ language, config, data ]);
    }

    async handleConnect() {
        let json = await ajax.get('action.php?route=account/return_form.token&language=' + local.get('language'));

        if (json.token) {
            this.#token = json.token;
		}
    }

    async handleSubmit(e) {
        e.preventDefault();

		await ajax.post('action.php?route=account/returns.save&language=' + local.get('language') + '&token=' + this.#token, {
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

customElements.define('return-form', ReturnForm);
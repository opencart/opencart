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

        return loader.template('account/return_form', [ language, data ]);
    }

    async handleConnect() {
        let json = await ajax.get('action.php?route=account/return_form.token&language=' + local.get('language'));

        if (json.has('token')) {
            this.#token = json.get('token');
		}
    }

    async handleSubmit(e) {
        e.preventDefault();

		await ajax.post({
			url: 'action.php?route=account/return_form&language=' + local.get('language') + '&token=' + this.#token,
			data: this.form.getData(),
            handleSend: () => {
                this.form.submitting = true;
            },
            handleComplete: () => {
                this.form.submitting = false;
            },
			handleSuccess: (json) => {
				console.log('onSuccess', json);
				
                // Display error messages
                if (json.has('error')) {
                    this.form.setError(json.get('error'));
                }

                // Display success message
                if (json.has('success')) {
                    this.form.alert.innerHTML = `<alert type="success">${json.get('success')}</alert>`;
                }
            },
            handleError: (e) => {
                console.log('onError', e);
            }
        });
	}
}

customElements.define('return-form', ReturnForm);
import { WebComponent } from '../index.js';
import { loader, ajax, cart, customer, local } from '../index.js';

// Language
const language = await loader.language('account/login');

export default class AccountLogin extends WebComponent {
	static formAssociated = true;
	#token = '';
	success = '';

    async render() {
		let data = new Map();

		data.set('success', this.success || customer.isLogged());

        return loader.template('account/login', [ language ]);
    }

    async handleConnect() {
        if (customer.isLogged()) return;

        let json = await ajax.get('action.php?route=account/login.token&language=' + local.get('language'));

        if (json.token) {
            this.#token = json.token;
		}

		console.log('Form:', this.form.value);

		this.submitter.state.set('submitting', true);
    }

    async handleSubmit(e) {
		e.preventDefault();
		
		console.log('Submitting form');
		
		if (customer.isLogged()) return;

		await ajax.post('action.php?route=account/login&language=' + local.get('language') + '&login_token=' + this.#token, {
			data: new FormData(this.form),
            handleSend: () => {
                this.submitter.state.set('submitting', true);
            },
            handleComplete: () => {
                this.button.state.set('submitting', false);
            },
			handleSuccess: (json) => {
				console.log('onSuccess', json);
				
                if (json.error) {
                    this.form.state.error = json.error;
                }

                // Display success message
                if (json.success) {
                    this.success = json.success;

					this.update();

                    customer.login(json.customer);

					if (json.products) {
						for (let [ key, value ] of Object.entries(json.products)) {
							cart.add(value.product_id, value.quantity, value.option, value.subscription_plan_id);
						}
					}
					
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

customElements.define('account-login', AccountLogin);
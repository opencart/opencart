import { WebComponent } from '../index.js';
import { loader, ajax, cart, customer, local } from '../index.js';

// Language
const language = await loader.language('account/login');

export default class CheckoutLogin extends WebComponent {
	static formAssociated = true;
	#token = '';

    async render() {
        //if (customer.isLogged()) return;

        return loader.template('checkout/login', [ language ]);
    }

    async handleConnect() {
        //if (customer.isLogged()) return;

        let json = await ajax.get('action.php?route=account/login.token&language=' + local.get('language'));

        if (json.token) {
            this.#token = json.token;
		}
    }

    async handleSubmit(e) {
        e.preventDefault();

		//if (customer.isLogged()) return;

		console.log('token', this.#token);
		
		await ajax.post('action.php?route=account/login&language=' + local.get('language') + '&login_token=' + this.#token, {
			data: new FormData(this.form),
			handleSend: () => {
                this.submitter.state.submitting = true;
            },
			handleComplete: () => {
				this.submitter.state.submitting = false;
            },
            handleSuccess: (json) => {
                if (json.error) {
                    this.form.state.error = json.error;
                }

                // Display success message
                if (json.success) {
                    this.form.state.success = json.success;

                    customer.login(json.customer);

                    if (json.products) {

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

customElements.define('checkout-login', CheckoutLogin);
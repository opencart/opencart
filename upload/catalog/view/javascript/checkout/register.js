import { WebComponent } from '../index.js';
import { loader, ajax, customer, local } from '../index.js';

// Config
const config = await loader.config('default');

// Language
const language = await loader.language('checkout/register');

export default class CheckoutRegister extends WebComponent {
	static formAssociated = true;
	#token = '';

	async render() {
		let data = new Map();

		data.set('account', this.hasAttribute('account') && this.getAttribute('account') == 'register');

		data.set('firstname', '');
		data.set('lastname', '');
		data.set('company', '');
	    data.set('email', '');
        data.set('telephone', '');

        return loader.template('checkout/register', [ language, config, data ]);
    }

    async handleConnect() {
        //if (customer.isLogged()) return;

        let json = await ajax.get('action.php?route=checkout/register.token&language=' + local.get('language'));

		console.log(json);

        if (json.token) {
            this.#token = json.token;
		}
    }

    async handleSubmit(e) {
		e.preventDefault();
		
		//if (customer.isLogged()) return;
		
		console.log(e);

		await ajax.post('action.php?route=checkout/register&language=' + local.get('language') + '&register_token=' + this.#token, {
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
					
                    //$('#input-shipping-method').val('');
                    //$('#input-payment-method').val('');
				}
				
                //$('#checkout-confirm').load('action.php?route=checkout/confirm.confirm&language={{ language }}');
            },
            handleError: (e) => {
                console.log('onError', e);
            }
        });
	}
	
	handleAgree(e) {
    	this.form.setAttribute('disabled', !e.target.hasAttribute('checked'));
    }
}

customElements.define('checkout-register', CheckoutRegister);
import { WebComponent } from '../index.js';
import { loader, ajax, local, customer } from '../index.js';

// Config
const config = await loader.config('default');

// Language
const language = await loader.language('information/gdpr');

export default class InformationGdpr extends WebComponent {
	static formAssociated = true;
	#token = '';

	async render() {
		let data = new Map();
		
		data.set('email', customer.getEmail());

        return loader.template('information/gdpr', [ language, config, data ]);
	}
	
	async handleConnect() {
		let json = await ajax.get('action.php?route=information/contact.token&language=' + local.get('language'));

        if (json.token) {
            this.#token = json.token;
		}
	}

    handleChange() {
        if (this.value == 'remove') {
            $('#collapse-remove').slideDown();
        } else {
            $('#collapse-remove').slideUp();
        }
    }

    async handleSubmit(e) {
        e.preventDefault();

		await ajax.post('action.php?route=information/gdpr.action&language=' + local.get('language') + '&customer_token=' + customer.getToken(), {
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

customElements.define('information-gdpr', InformationGdpr);
import { WebComponent } from '../index.js';
import { loader, ajax, customer, local } from '../index.js';

// Config
const config = await loader.config('default');

// Language
const language = await loader.language('account/address_list');

export default class AddressList extends WebComponent {
    render() {
        if (!customer.isLogged()) return;

        let data = new Map();

        data.set('addresses', customer.getAddresses());

        return loader.template('account/address_list', [ data, language, config ]);
    }

    async handleDelete(e) {
        e.preventDefault();

        //if (!customer.isLogged()) return;

        await ajax.get('action.php?route=account/address.delete&language=' + local.get('language') + '&customer_token=' + customer.getToken() + '&address_id=' + e.target.value, {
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

                if (json.success) {
                    this.form.state.success = json.success;

                    this.update();
                }
            },
            handleError: (e) => {
                console.log('onError', e);
            }
        });
    }
}

customElements.define('address-list', AddressList);
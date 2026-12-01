import { WebComponent } from '../index.js';
import { loader, customer } from '../index.js';

// Language
const language = await loader.language('account/download');

export default class AccountDownload extends WebComponent {
    async render() {
        if (!customer.isLogged()) return;

        let data = new Map();

        data.set('downloads', []);

        return loader.template('account/download', [ data, language ]);
    }
}

customElements.define('account-download', AccountDownload);
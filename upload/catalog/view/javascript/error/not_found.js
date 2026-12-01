import { WebComponent} from '../index.js';
import { loader } from '../index.js';

export default class ErrorNotFound extends WebComponent {
    async render() {
        return loader.template('information/not_found', [ language, config, data ]);
    }
}

customElements.define('error-not-found', ErrorNotFound);
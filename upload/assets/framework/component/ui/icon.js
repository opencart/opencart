import { WebComponent } from '../../framework.js';

customElements.define('ui-alert', class extends WebComponent {
	render() {
		return '<i class="fa-solid fa-circle-check"></i>';
	}
});
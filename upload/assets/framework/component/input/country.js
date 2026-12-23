import { WebComponent } from '../../framework.js';
import { loader, local } from '../../framework.js';

/**
 * input-country
 *
 * @example <input-country name="" value="" target="" input-id=""></input-country>
 *
 * @tag     input-country
 *
 * @attr   string   name   name of the form element
 *
 * optional required disabled
 */
// Storage
const countries = await loader.storage('localisation/country');

class InputCountry extends WebComponent {
	static formAssociated = true;
	static observedAttributes = [
        'value',
        'required',
        'disabled',
        'readonly',
		'hidden'
    ];

	get label() {
		return this.hasAttribute('label') ? this.getAttribute('label') : '';
	}

	get name() {
		return this.getAttribute('name');
	}

	get value() {
		return this.getAttribute('value');
	}
	
	set value(value) { 
		this.setAttribute('value', value);
	}

	get required() {
		return this.hasAttribute('required');
	}

	set required(value) { 
		this.toggleAttribute('required', value == true);
	}

	get disabled() {
		return this.hasAttribute('disabled');
	}

	set disabled(value) { 
		this.toggleAttribute('disabled', value == true);
	}

	get readonly() {
		return this.hasAttribute('readonly');
	}

	set readonly(value) { 
		this.toggleAttribute('readonly', value == true);
	}
	
	get hidden() {
		return this.hasAttribute('hidden');
	}

	set hidden(value) { 
		this.toggleAttribute('hidden', value == true);
	}

	handleConnect() { 
		let country = countries.find(country => country.country_id === this.value);

		if (country) { 
			this.setAttribute('postcode', country.postcode_required);
		}
	}

	render() {
		return `
			<label @ref="label" for="input-country">${this.label}</label>
			<select name="${this.name}" id="input-country"${this.disabled ? ` disabled` : ``}${this.readonly ? ` readonly` : ``}${this.required ? ` required` : ``} @ref="input" @change="onChange" class="form-control">${this.html}${countries.map(country => `<option value="${country.country_id}"${country.country_id === this.value ? ` selected` : ``}>${country.description[local.get('language')] ? country.description[local.get('language')].name : ``}</option>`).join('')}</select>
			<div @ref="error" class="invalid-feedback"></div>
        `;
	}
	
    // A native change event does not leave the shadow root, so send it on.
	onChange(e) {
		this.value = e.target.value;
	}

	handleValue(name, value_new, value_old) {
		this.update();
	}
}

customElements.define('input-country', InputCountry);
import { WebComponent } from '../../framework.js';

export class InputSelect extends WebComponent {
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

	render() {
		let elements = this.querySelectorAll('option');

		return `
			<label @ref="label" for="input-select">${this.label}</label>
			<select name="${this.name}" id="input-select"${this.disabled ? ` disabled` : ``}${this.readonly ? ` readonly` : ``}${this.required ? ` required` : ``} @ref="input" @change="onChange" class="form-control">${elements.forEach((element, i) => `<option value="${element.value}"${this.value == element.value ? ` selected` : ``}>${element.label}</option>`)}</select>
			<div @ref="error" class="invalid-feedback"></div>
        `;
	}
		
    // A native change event does not leave the shadow root, so send it on.
    onChange(e) {
        this.value = e.target.value;
	}
	
    handleValue(name, value) {
		this.internal.setFormValue(value);

		if (value !== this.input.value) this.update();
	}
	
	handleRequired(name, value) {
		this.input.toggleAttribute('required', value !== null);
	}

	handleDisabled(name, value) {
		this.input.toggleAttribute('disabled', value !== null);
	}

	handleReadonly(name, value) {
		this.input.toggleAttribute('readonly', value !== null);
	}

    // Updates the field in place, so nothing the user typed (or focus) is lost.
    setError(error) {
		if (error == '') {
			this.error.textContent = '';

			this.input.classList.remove('is-invalid');

			this.internal.states.delete('invalid');
		} else { 
			this.input.classList.toggle('is-invalid', true);

			this.error.textContent = error;

			this.internal.states.add('invalid');
			
			//this.input.setCustomValidity(error);
		}
	}
	
	validate() { 
		if (!this.input.checkValidity()) {
			this.internal.setValidity(this.input.validity, this.input.validationMessage, this.input);
		} else {
			this.internal.setValidity({});
		}
	}

	reportValidity() {
		return this.internal.reportValidity();
	}

	checkValidity() {
		return this.internal.checkValidity();
	}
}

customElements.define('input-select', InputSelect);

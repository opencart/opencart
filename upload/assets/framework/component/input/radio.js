import { WebComponent } from '../../framework.js';

customElements.define('input-radio', class extends WebComponent {
	static formAssociated = true;
	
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
	
	constructor() {
		super();

		this.elements = this.querySelectorAll('input-radio');
	}

	render() {
		return `
			<label @ref="label">${this.label}</label>
			<div @ref="input">
			${Array.from(this.elements).map((element, i) => `
				<div class="form-check">
				  <input type="radio" name="${this.name}" value="${element.value}" id="input-radio-${i}" class="form-check-input" @change="onChange"${this.value == element.value ? ` checked` : ``}/>
				  <label for="input-radio-${i}" class="form-check-label">${element.label}</label>
				</div>
			`).join('')}
			</div>
			<div @ref="error" class="invalid-feedback"></div>
		`;
	}

	onChange(e) {
		if (e.target.checked) this.value = e.target.value;
	}

	handleValue(name, value) {
		this.update();
	}
	
	// Updates the field in place, so nothing the user typed (or focus) is lost.
	setError(error) {
		this.input.classList.toggle('is-invalid', !!error);

		this.error.textContent = error ?? '';

		if (error) {
			this.internal.states.add('invalid');
		} else {
			this.internal.states.delete('invalid');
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
});
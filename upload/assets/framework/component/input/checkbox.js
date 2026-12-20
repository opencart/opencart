import { WebComponent } from '../../framework.js';

customElements.define('input-checkbox', class extends WebComponent {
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

	render() {
		return `
			<div class="form-check">
			  <input type="checkbox" name="${this.name}" value="${this.value}" id="input-checkbox" class="form-check-input" @change="onChange"/>
			  <label for="input-checkbox" class="form-check-label">${this.label}</label>
			</div>
			<div @ref="error" class="invalid-feedback"></div>
		`;
    }

    onChange(e) {
		this.toggleAttribute('checked', e.target.checked);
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
});

customElements.define('checkbox-group', class extends WebComponent {
	get label() {
		return this.hasAttribute('label') ? this.getAttribute('label') : '';
	}

	get name() {
		return this.getAttribute('name');
	}

	get value() {
		let stack = [];

		let elements = this.querySelectorAll('input-checkbox');

		for (let element of elements) {
			if (element.checked) { 
				stack.push(element.value);
			}
        }

		return stack;
	}
	
	set value(value) { 
		this.setAttribute('value', value);
	}
	
	get hidden() {
		return this.hasAttribute('hidden');
	}

	set hidden(value) { 
		this.toggleAttribute('hidden', value == true);
	}

	constructor() {
		super();

		this.elements = this.querySelectorAll('input-checkbox');
	}

	render() {
		return `
			<label @ref="label">${this.label}</label>
			<div @ref="input">${Array.from(this.elements).map((element, i) => `<div class="form-check">${element.outerHTML}</div>`).join('')}</div>
			<div @ref="error" class="invalid-feedback"></div>
		`;
	}
});
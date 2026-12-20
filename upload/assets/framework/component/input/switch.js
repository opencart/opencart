import { WebComponent } from '../../framework.js';

customElements.define('input-switch', class extends WebComponent {
    static formAssociated = true;
    static observedAttributes = [
		'value',
		'checked',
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
        return this.hasAttribute('checked') ? this.getAttribute('value') : '';
    }
	
    get checked() {
        return this.hasAttribute('checked');
    }
	
    get required() {
        return this.hasAttribute('required');
    }

    get disabled() {
        return this.hasAttribute('disabled');
    }

    get readonly() {
        return this.hasAttribute('readonly');
	}
	
	get hidden() {
		return this.hasAttribute('hidden');
	}

	set hidden(value) { 
		this.toggleAttribute('hidden', value == true);
	}

    render() {
		return `
			<label @ref="label" for="input-switch">${this.label}</label>
			<div class="form-switch form-switch-lg"><input type="hidden" name="${this.name}" value=""/><input type="checkbox" name="${this.name}" value="${this.value}" id="input-switch"${this.checked ? ` checked` : ``}${this.disabled ? ` disabled` : ``}${this.readonly ? ` readonly` : ``} @ref="input" @change="onChange" class="form-check-input"/></div>
			<div @ref="error" class="invalid-feedback"></div>
		`;
    }

    onChange(e) {		
		this.toggleAttribute('checked', e.target.checked);
    }

    handleValue(name, value) {
		this.internal.setFormValue(value);

		if (value !== this.input.value) this.update();
	}

    // Updates the field in place, so nothing the user typed (or focus) is lost.
    handleChecked(name, value) {
		this.input.toggleAttribute('checked', value !== null);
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
});
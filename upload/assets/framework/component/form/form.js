import { WebComponent } from '../../framework.js';

customElements.define('form-submit', class extends HTMLFormElement {
	static formAssociated = true;
	static observedAttributes = [
		'submitting',
		'disabled'
	];

	get submitting() {
		return this.hasAttribute('submitting');
	}

	set submitting(value) {
		this.toggleAttribute('submitting', value == true);
	}

	get disabled() {
		return this.hasAttribute('disabled');
	}

	set disabled(value) {
		this.toggleAttribute('disabled', value == true);
	}
	
	constructor() {

		console.log('Form initialized');
	}
	
	async connectedCallback() {
		console.log('Form connected');
	}

	async disconnectedCallback() {
		console.log('Form disconnected');
	}

	async adoptedCallback() {
		await this.update();
	}

	async attributeChangedCallback(name, value_old, value_new) {
		
	}

	render() {
		return 'hi';
	}
	
	onSubmit(e) {
		e.preventDefault();

		this.emit('custom-submit');
	}

	getInputs() {
		return this.root.querySelectorAll('[name]');
	}

	getInput(name) {
		return this.root.querySelector(`[name="${name}"]`);
	}
	
	getData() {	 	
		let form = new FormData();

		for (let input of this.getInputs()) form.append(input.name, input.value);

		return form;
	}

	submit() { 
		this.element.requestSubmit();
	}

	handleSubmitting(name, value) {
		if (this.submitter) this.submitter.submitting = value !== null;
    }
	
	handleDisabled(name, value) {
		if (this.submitter) this.submitter.disabled = value !== null;
	}

	setSuccess(success) {
		if (this.alert) this.alert.innerHTML = `<ui-alert type="success">${success}</ui-alert>`;

		let inputs = this.getInputs();

		for (let input of inputs) {
			if (typeof input.setError === 'function') input.setError('');
		}
	}

	setError(error) {
		if (this.alert) this.alert.innerHTML = ``;

		if (typeof error === 'string') {
			if (this.alert) this.alert.innerHTML = `<ui-alert type="error">${error}</ui-alert>`;
						
			return;
		}

		if (error.warning && this.alert) this.alert.innerHTML = `<ui-alert type="warning">${error.warning}</ui-alert>`;
		
		let inputs = this.getInputs();
		
		for (let input of inputs) {
			if (input.name in error) {
				if (typeof input.setError === 'function') input.setError(error[input.name]);
			} else {
				if (typeof input.setError === 'function') input.setError('');
			}
		}
	}
}); 

import { Global } from './global.js';
import { State } from './state.js';

class Profile { 
	data = new Map();

	create(key, element) {
		if (!this.data.has(key)) return null;
		
		const instance = new (this.data.get(key))(element);
		
		// Attach the instance to the element under the profile key
		Object.defineProperty(element, key, {
			get: () => instance,
			configurable: true
		});

		return instance;
	}

	set(key, value) {
		this.data.set(key, value);
	}

	get(key) {
		if (!this.data.has(key)) return;
			
		return this.data.get(key);
	}

	has(key) {
		return this.data.has(key);
	}

	delete(key) {
		this.data.delete(key);
	}
}

class BaseElement {	
	states() {
		return {};
	}
	
	constructor(element) {
		console.log('Initializing ProxyElement for', element);

		this.element = element;
		this.state = new State(this.states(), this.stateChangedCallback);
		
		Object.defineProperty(this.element, 'state', {
			get: () => this.state,
			configurable: true
		});
	}

	stateChangedCallback(name, value, value_old) {
		let key = 'handle' + name.split(/[_-]/).map(part => part.charAt(0).toUpperCase() + part.slice(1)).join(``);
		
		if (typeof this[key] === 'function') this[key](name, value, value_old);
	}

	destroy() {
		if (this.element && '_element' in this.element) delete this.element._element;
	}
}

class Form {
	states() {
		return {
			success: '',
			error: []
		};
	}
	
	constructor(element) {
		console.log('Initializing ProxyElement for', element);

		this.element = element;
		this.state = new State(this.states(), this.stateChangedCallback);
		
		Object.defineProperty(this.element, 'state', {
			get: () => this.state,
			configurable: true
		});
	}
	
	stateChangedCallback(name, value, value_old) {
		let key = 'handle' + name.split(/[_-]/).map(part => part.charAt(0).toUpperCase() + part.slice(1)).join(``);
		
		if (typeof this[key] === 'function') this[key](name, value, value_old);
	}

	handleSuccess(success) {
		if (this.element.querySelector('ui-alert')) this.alert.innerHTML = `<ui-alert type="success">${success}</ui-alert>`;
		
		let inputs = this.element.elements;
		
		for (let input of inputs) {
			input.classList.remove('in-valid');
		}
	}

	handleError(error) {
		if (this.alert) this.alert.innerHTML = ``;

		if (typeof error === 'string') {
			if (this.alert) this.alert.innerHTML = `<ui-alert type="error">${error}</ui-alert>`;
						
			return;
		}

		if (error.warning && this.alert) this.alert.innerHTML = `<ui-alert type="warning">${error.warning}</ui-alert>`;
		
		let inputs = this.element.elements;
		
		for (let input of inputs) {
			if (input.name in error) {
				if (typeof input.setError === 'function') input.setError(error[input.name]);
			} else {
				if (typeof input.setError === 'function') input.setError('');
			}
		}
	}
}

class Button {
	states() {
		return {
			submitting: false,
			disabled: false
		};
	}

	get disabled() {
		return this.element.hasAttribute('disabled');
	}
	
	set disabled(value) {
		this.element.toggleAttribute('disabled', value == true);
	}
	
	get hidden() {
		return this.element.hasAttribute('hidden');
	}

	set hidden(value) {
		this.element.toggleAttribute('hidden', value == true);
	}

	constructor(element) {
		this.element = element;
		this.html = this.element.innerHTML;
		this.state = new State(this.states(), this.stateChangedCallback);
		
		Object.defineProperty(this.element, 'state', {
			get: () => this.state,
			configurable: true
		});
	}
	
	stateChangedCallback(name, value, value_old) {
		let key = 'handle' + name.split(/[_-]/).map(part => part.charAt(0).toUpperCase() + part.slice(1)).join(``);
		
		if (typeof this[key] === 'function') this[key](name, value, value_old);
	}

	handleSubmitting(value) {
		if (value == true) {
			this.element.style.width = this.element.offsetWidth + 'px';
			this.element.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i>';
			this.element.toggleAttribute('disabled', true);
		} else {
			this.element.style.width = '';
			this.element.innerHTML = this.html;
			this.element.toggleAttribute('disabled', false);
		}
	}
}

class Link {
	constructor(element) {
		console.log('Link class initialized');

		this.element = element;
		this.element.addEventListener('click', e => this.onClick(e));
	}

	onClick(e) {
		e.preventDefault();		

		console.log('Link clicked');
		
		let href = this.element.getAttribute('href');
		
		if (href == null) return;
		
		Global.get('content').setAttribute('src', href);
	}

	destroy() {
		if (typeof this.element !== 'undefined') this.element.removeEventListener('click', e => this.onClick(e));
	}
}

class Dialog {
	constructor(element) {
		console.log('Dialog class initialized');

		this.element = element;
		this.element.addEventListener('click', e => this.onClick(e));
	}

	onClick(e) {
		e.preventDefault();

		console.log('Dialog clicked');

		let href = this.element.getAttribute('href');
		
		if (href == null) return;
		
		Global.get('dialog').setAttribute('src', href);
	}

	destroy() {
		if (typeof this.element !== 'undefined') this.element.removeEventListener('click', e => this.onClick(e));
	}
}

let profile = new Profile();

profile.set('button', Button);
profile.set('link', Link);
profile.set('dialog', Dialog);
profile.set('form', Form);

export { profile };
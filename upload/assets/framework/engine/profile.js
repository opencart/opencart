import { Global } from './global.js';
import { State } from './state.js';

class Profile { 
	data = new Map();

	create(key, element, refs) {
		if (!this.data.has(key)) return null;
		
		const test = new (this.data.get(key))(element);

		Object.assign(element, {
			form: test,
			state: test.state,
			get: () => {

			}
		});


		// Create a Proxy
		const proxy = new Proxy(element, {
			get(target, property) {
				console.log("Getting: " + property);     // safe forwarding
				
				return Reflect.get(target, property);
			},
			set(target, property, value) {
				console.log("Setting: " + property);     // safe forwarding
				
				return Reflect.set(target, property, value);
			}
		});

		return element;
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



class ProxyElement {
	#refs = new Map();
	#states = {};
	
	constructor(element, refs) {
		console.log('Initializing ProxyElement for', element);

		this.element = element;
		this.#refs = refs;
		this.state = new State(this.#states, this.stateChangedCallback);
 
		return new Proxy(this, {
            get: (target, key, receive) => {				
				if (key in target) return Reflect.get(target, key, receive);
			
                return this.#refs.get(key);
			},
			has: (target, key) => {
				return key in target || this.#refs.has(key);
			}
		});
		
		Object.assign(this.element, {
			form: this,
			state: this.state
		});
	}

	stateChangedCallback(name, value, value_old) {
		console.log(`State changed for ${name}:`, value, value_old);

		let key = 'handle' + name.split(/[_-]/).map(part => part.charAt(0).toUpperCase() + part.slice(1)).join(``);
		
		console.log(`Calling handler for ${key}`);

		if (typeof this[key] === 'function') this[key](name, value, value_old);
	}

	destroy() {
		if (this.element && '_element' in this.element) delete this.element._element;
	}
}

class Form {
	static states() {
		return {
			success: '',
			error: []
		};
	}
	
	HandleSuccess(success) {
		if (this.element.querySelector('ui-alert')) this.alert.innerHTML = `<ui-alert type="success">${success}</ui-alert>`;
		
		let inputs = this.element.elements;
		
		for (let input of inputs) {
			input.classList.remove('in-valid');
		}
	}

	HandleError(error) {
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

class Button extends ProxyElement {
	static states() {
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

	constructor(element, refs) {
		super(element, refs);
		
		console.log('Button class initialized');

		this.element = element;
		this.html = this.element.innerHTML;
	}

	HandleSubmitting(value) {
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

class Link extends ProxyElement {
	element;

	constructor(element) {
		super(element);
		
		this.element = element;
		this.element.addEventListener('click', e => this.onClick(e));
	}

	onClick(e) {
		e.preventDefault();		

		let href = this.element.getAttribute('href');
		
		if (href == null) return;
		
		Global.get('content').setAttribute('src', href);
	}
}

class Dialog extends ProxyElement {
	constructor(element) {
		super(element);

		this.element = element;
		this.element.addEventListener('click', e => this.onClick(e));
	}

	onClick(e) {
		e.preventDefault();		

		let href = this.element.getAttribute('href');
		
		if (href == null) return;
		
		Global.get('dialog').setAttribute('src', href);
	}
}

let profile = new Profile();

profile.set('button', Button);
profile.set('link', Link);
profile.set('dialog', Dialog);
profile.set('form', Form);

export { profile };
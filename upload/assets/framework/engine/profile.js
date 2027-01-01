import { Global } from './global.js';
import { State } from './state.js';

class Profile { 
	data = new Map();

	create(key, element) {
		if (!this.data.has(key)) return null;
		
		const instance = new (this.data.get(key))(element);
		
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

class Form {
	states() {
		return {
			success: '',
			error: []
		};
	}
	
	constructor(element) {
		this.element = element;

		Object.defineProperty(this.element, 'form', {
			get: () => this,
			configurable: true
		});
		
		this.state = new State(this.states(), this.stateChangedCallback.bind(this));
		
		Object.defineProperty(this.element, 'state', {
			get: () => this.state,
			configurable: true
		});
	}
	
	stateChangedCallback(changed, snapshot) {
		console.log(changed, snapshot);

		
		if (changed.includes('success')) this.handleSuccess(snapshot.success);
		if (changed.includes('error')) this.handleError(snapshot.error);
	}

	handleSuccess(success) {
		console.log(success);



		if (this.alert) this.alert.innerHTML = `<ui-alert type="success">${success}</ui-alert>`;
		
		let inputs = this.element.elements;
		
		for (let input of inputs) {
			input.classList.remove('in-valid');
		}
	}

	handleError(error) {
		console.log(error);
		console.log(this);
		
		console.log('alert', this.alert);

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

// Button
export class Button {
	constructor(element) {
		this.element = element;
		this.html = this.element.innerHTML;

		Object.defineProperty(this.element, 'button', {
			get: () => this,
			configurable: true
		});

		this.state = new State(this.states(), this.stateChangedCallback.bind(this));
		
		Object.defineProperty(this.element, 'state', {
			get: () => this.state,
			configurable: true
		});
	}
	
	states() {
		return {
			submitting: false,
			disabled: false
		};
	}

	stateChangedCallback(changed, snapshot) {
		if (changed.includes('submitting')) this.handleSubmitting(snapshot.submitting);
		if (changed.includes('disabled')) this.handleDisabled(snapshot.disabled);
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

	handleDisabled(value) {
		this.element.toggleAttribute('disabled', value == true);
	}
}

// Link
class Link {
	constructor(element) {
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
		this.element.removeEventListener('click', e => this.onClick(e));
	}
}

// Dialog
class Dialog {
	constructor(element) {
		this.element = element;
		this.element.addEventListener('click', e => this.onClick(e));
	}

	onClick(e) {
		e.preventDefault();

		let link = e.composedPath().find(element => element.tagName === 'A');
	
		if (!link) return;

		let href = link.getAttribute('href');

		if (href == null) return;

		let dialog = Global.get('dialog');
		
		let element = dialog.querySelector('nav-dialog');

		element.setAttribute('src', href);
			
		dialog.show();
	}

	destroy() {
		this.element.removeEventListener('click', e => this.onClick(e));
	}
}

let profile = new Profile();

profile.set('form', Form);
profile.set('button', Button);
profile.set('link', Link);
profile.set('dialog', Dialog);

export { profile };
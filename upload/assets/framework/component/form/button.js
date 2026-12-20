import { WebComponent } from '../../framework.js';

class ButtonSubmit extends HTMLElement {
	//static formAssociated = true;
    static observedAttributes = [
        'submitting',
        'disabled'
	];

	get submitting() {
		return this.hasAttribute('submitting');
	}
	
	set submitting(value) {
		if (value !== null) {
			this.element.style.width = this.offsetWidth + 'px';
			this.element.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i>';
			this.element.toggleAttribute('disabled', true);
		} else {
			this.element.style.width = '';
			this.element.innerHTML = this.html;
			this.element.toggleAttribute('disabled', false);
		}
	}

	get disabled() {
		return this.hasAttribute('disabled');
	}
	
	set disabled(value) {
		this.toggleAttribute('disabled', value == true);
	}
	
	get hidden() {
		return this.hasAttribute('hidden');
	}

	set hidden(value) { 
		this.toggleAttribute('hidden', value == true);
	}

	constructor() { 
		super();
	
		this.html = this.innerHTML;

		console.log('Button initialized');

		this.addEventListener('click', this.handleClick.bind(this));
	}

	connectedCallback() {
		console.log('Button connected');
 
		this.addEventListener('click', this.handleClick.bind(this));
	}

	async disconnectedCallback() {
		console.log('Button disconnected');
	}

	//async render() {
        //return `${this.html}`;
    //}

	handleClick(e) {
		console.log('Button clicked');

		//this.emit('custom-click');
	}

	handleSubmitting(name, value) {

	}

	handleDisabled(name, value) {
		this.element.toggleAttribute('disabled', value !== null);
	}
}

customElements.define('button-submit', ButtonSubmit); 





import { WebComponent } from '../../framework.js';

class NavLink extends WebComponent {
	constructor() {
		super();
		
		this.addEventListener('click', this.onClick.bind(this));
		//
	}

	handleConnect() {
		
	}

	onClick(e) {
		e.preventDefault();
		
		let link = e.composedPath().find(element => element.tagName === 'A');
		
		console.log(link);

		// If element clicked has no A tag in the DOM path.
		if (!link) return;
		
		let href = link.getAttribute('href');
		
		if (href == null) return;
		
		this.global.get('content').setAttribute('src', href);
	}
}

customElements.define('nav-link', NavLink, { extends: 'a' });
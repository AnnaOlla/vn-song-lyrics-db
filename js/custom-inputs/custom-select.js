// Dependencies:
// -- prepare-entity-name-for-filtering.js

function customSelectFilterOptions(e) {
	const select      = e.target;
	const filterValue = prepareEntityNameForFiltering(select.value);
	const regexp      = new RegExp(filterValue, 'i');
	
	const optionList  = select.nextElementSibling;
	const options     = optionList.children;
	
	for (const option of options) {
		const names = option.children;
		let isMatch = false;
		
		for (const name of names) {
			const content = prepareEntityNameForFiltering(name.textContent);
			
			isMatch = isMatch || regexp.test(content);
		}
		
		if (isMatch) {
			option.style.display = '';
		} else {
			option.style.display = 'none';
		}
	}
}

function customSelectOnFocus(e) {
	const wrapper     = e.target.parentElement;
	const actualInput = e.target;
	const hiddenInput = actualInput.previousElementSibling;
	const optionList  = e.target.nextElementSibling;
	
	// Prevent reopening if was already open (used by optionList's scrollbar)
	if (optionList.checkVisibility() === true) {
		return;
	}
	
	// Difference: first saved as string, second saved as boolean
	wrapper.setAttribute('aria-expanded', true);
	optionList.hidden = false;
	
	actualInput.setAttribute('data-current-value', actualInput.value ?? '');
	hiddenInput.setAttribute('data-current-value', hiddenInput.value ?? '');
	
	actualInput.value = '';
	hiddenInput.value = '';
	
	actualInput.placeholder = actualInput.getAttribute('data-placeholder-filter') ?? '';
	
	customSelectFilterOptions(e);
	
	const bodyHeightBefore   = document.body.scrollHeight;
	optionList.style.display = 'block';
	const bodyHeightAfter    = document.body.scrollHeight;
	
	if (bodyHeightAfter > bodyHeightBefore) {
		const currentHeight = optionList.offsetHeight;
		const extraHeight   = bodyHeightAfter - bodyHeightBefore;
		
		optionList.style.maxHeight = currentHeight - extraHeight + "px";
	}
}

function customSelectOnBlur(e) {
	const wrapper        = e.target.parentElement;
	const actualInput    = e.target;
	const hiddenInput    = actualInput.previousElementSibling;
	const optionList     = actualInput.nextElementSibling;
	const clickedElement = e.relatedTarget;
	
	if (clickedElement !== null && clickedElement.parentElement === optionList && !clickedElement.hasAttribute('disabled')) {
		actualInput.value = clickedElement.children[0].innerText;
		hiddenInput.value = clickedElement.getAttribute('data-value');
		
		emulateEvent(hiddenInput, 'change');
	} else if (clickedElement === optionList) {
		// Scrollbar was clicked: return focus and do nothing
		// (does not work for disabled options)
		actualInput.focus();
		return;
	} else {
		actualInput.value = actualInput.getAttribute('data-current-value') ?? '';
		hiddenInput.value = hiddenInput.getAttribute('data-current-value') ?? '';
	}
	
	// Difference: first saved as string, second saved as boolean
	wrapper.setAttribute('aria-expanded', false);
	optionList.hidden = true;
	
	actualInput.removeAttribute('data-current-value');
	hiddenInput.removeAttribute('data-current-value');
	
	actualInput.placeholder = actualInput.getAttribute('data-placeholder-select') ?? '';
	
	optionList.style.display = 'none';
	actualInput.blur();
}

function customSelectOnInput(e) {
	customSelectFilterOptions(e);
}

/* function main() */ {
	const selects = document.querySelectorAll('.custom-select');
	
	for (const select of selects) {
		const actualInput = select.children[1];
		
		actualInput.addEventListener('focus', customSelectOnFocus);
		actualInput.addEventListener('blur',  customSelectOnBlur);
		actualInput.addEventListener('input', customSelectOnInput);
	}
}

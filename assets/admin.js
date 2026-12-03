(function () {
	var tabs = document.querySelectorAll('#dale-settings-tabs .dale-nav-tab');
	var panes = document.querySelectorAll('.dale-tab-pane');

	function activateTab(targetTabId) {
		tabs.forEach(function (tab) {
			if (tab.getAttribute('data-tab') === targetTabId) {
				tab.classList.add('active');
			} else {
				tab.classList.remove('active');
			}
		});
		panes.forEach(function (pane) {
			if (pane.id === targetTabId) {
				pane.classList.add('active');
			} else {
				pane.classList.remove('active');
			}
		});
		try {
			localStorage.setItem('dale_enterprise_active_settings_tab', targetTabId);
		} catch (e) {
			// Storage can be blocked; the default tab still works.
		}
	}

	tabs.forEach(function (tab) {
		tab.addEventListener('click', function (event) {
			event.preventDefault();
			activateTab(this.getAttribute('data-tab'));
		});
	});

	var saved = '';
	try {
		saved = localStorage.getItem('dale_enterprise_active_settings_tab') || '';
	} catch (e) {
		saved = '';
	}
	if (saved && document.getElementById(saved)) {
		activateTab(saved);
	}
})();

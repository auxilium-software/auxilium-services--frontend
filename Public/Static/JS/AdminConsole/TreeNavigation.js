(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', initMenuToggle);

    function initMenuToggle()
    {
        const navigation = document.getElementById('AdminNavigation');
        const toggle = document.getElementById('AdminNavigationToggle');

        if (!navigation || !toggle) return;

        function setOpen(isOpen)
        {
            navigation.classList.toggle('is-open', isOpen);
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }

        toggle.addEventListener('click', function() {
            setOpen(!navigation.classList.contains('is-open'));
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && navigation.classList.contains('is-open'))
            {
                setOpen(false);
                toggle.focus();
            }
        });
    }

})();

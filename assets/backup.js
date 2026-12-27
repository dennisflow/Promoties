document.querySelectorAll('.ip-backup-actions').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const deleting = event.submitter?.value === 'verwijderen';
        const file = form.elements.bestand.value;
        const message = deleting
            ? `Back-up ${file} definitief verwijderen?`
            : `Back-up ${file} terugzetten? De plugin maakt eerst een veiligheidsback-up van de huidige instellingen en statistieken.`;

        if (!event.submitter || !window.confirm(message)) {
            event.preventDefault();
            return;
        }
        form.elements.bevestigen.value = '1';
    });
});

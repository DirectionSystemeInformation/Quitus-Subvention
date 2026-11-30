<script @nonce>
    // Toute la ligne ouvre le détail ; le lien reste la cible clavier.
    document.querySelectorAll('tr[data-href]').forEach(ligne => {
        ligne.addEventListener('click', event => {
            if (event.target.closest('a, button, form') || window.getSelection().toString()) return;
            window.location.href = ligne.dataset.href;
        });
    });
</script>

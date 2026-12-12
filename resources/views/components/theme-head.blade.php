<meta name="color-scheme" content="light dark">
<script>
    (() => {
        try {
            const theme = localStorage.getItem('bunyan-theme');
            if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme;
        } catch {}
    })();
</script>
<link rel="icon" href="{{ asset('images/brand/favicon.ico') }}" sizes="any">

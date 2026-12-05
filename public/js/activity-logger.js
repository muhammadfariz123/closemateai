window.logSysActivity = function(type, actor, title, desc, icon, color) {
    // Save directly to backend DB (no localStorage fallback)
    fetch('/api/activities', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        body: JSON.stringify({ type, actor, title, desc, icon, color })
    }).catch(e => console.error('Failed to log activity:', e));
};

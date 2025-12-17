// BirdTurds Cache Buster v44.3.101
const SITE_VERSION = 'v44.3.101';

(function() {
  // Log version
  console.log('✅ Version current:', SITE_VERSION);
  
  // Check for version mismatch and force reload if needed
  const storedVersion = localStorage.getItem('birdturds_version');
  if (storedVersion && storedVersion !== SITE_VERSION) {
    console.log('🔄 Version changed from', storedVersion, 'to', SITE_VERSION, '- refreshing...');
    localStorage.setItem('birdturds_version', SITE_VERSION);
    // Clear caches
    if ('caches' in window) {
      caches.keys().then(keys => keys.forEach(k => caches.delete(k)));
    }
    // Unregister service workers
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.getRegistrations().then(regs => {
        regs.forEach(r => r.unregister());
      });
    }
    // Reload after brief delay
    setTimeout(() => location.reload(true), 100);
  } else {
    localStorage.setItem('birdturds_version', SITE_VERSION);
  }
})();

    </div><!-- /.content -->
  </main>
</div>
<script>
  document.getElementById('theme-toggle')?.addEventListener('click', function () {
    var root = document.documentElement;
    var next = root.dataset.theme === 'light' ? 'dark' : 'light';
    root.dataset.theme = next;
    try { localStorage.setItem('theme', next); } catch (e) {}
  });

  // Konfirmasi untuk aksi hapus.
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!confirm(f.dataset.confirm)) ev.preventDefault();
    });
  });
</script>
</body>
</html>

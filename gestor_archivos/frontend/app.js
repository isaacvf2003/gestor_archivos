// frontend/app.js
// al principio de app.js
function api(url, options = {}) {
  return fetch(url, { credentials: 'same-origin', ...options });
}

new Vue({
  el: "#app",
  data: {
    user: null,
    heartbeatId: null,
    login: { usuario: '', clave: '' },
    loginError: false,
    usuarios: [],
    showRenameForm: false,
    renameCarpetaNombre: '',
    renameCarpetaSel: null,
    carpetas: [],
    eliminandoCarpeta: false,
    archivos: [],
    archivosTotal: 0,
    ultimosArchivos: [],
    breadcrumb: [],
    usuarioSeleccionado: null,
    carpetaSeleccionada: null,
    carpetaPadre: null,
    showUserForm: false,
    nuevoUsuario: { nombre: '', usuario: '', clave: '', es_admin: false },
    showFolderForm: false,
    nuevaCarpeta: { nombre: '' },
    descripcionArchivo: '',
    page: 'carpetas',
    menuAbierto: false, // Menú hamburguesa móvil
  },
  created() {
    // Mantener sesión tras recarga
   api("../backend/login.php", {
  method: "POST",
  headers: { "Content-Type": "application/json" },
  body: JSON.stringify({ check: true })
  })
      .then(r => r.json()).then(d => {
        if (d.ok) {
          this.user = {nombre: d.nombre, admin: d.admin, id: d.usuario_id};
          this.page = this.user.admin ? 'dashboard' : 'carpetas';
          this.cargarTodo();
          this.startHeartbeat();               // 👈 ARRANCAR heartbeat al restaurar sesión
        }
      });
  },

  mounted() {
    // Cerrar menú si clic fuera del sidebar o menú hamburguesa
    document.addEventListener('click', this.handleClickOutsideMenu);
    // Cerrar con escape
    document.addEventListener('keyup', this.handleEscapeMenu);
  },
  beforeDestroy() {
    document.removeEventListener('click', this.handleClickOutsideMenu);
    document.removeEventListener('keyup', this.handleEscapeMenu);
  },
  methods: {
    
    cambiarPagina(p) {
      this.page = p;
      this.menuAbierto = false; // Cerrar menú al navegar
      if (p === 'carpetas') {
        this.carpetaPadre = null;
        this.carpetaSeleccionada = null;
        this.usuarioSeleccionado = null;
        this.breadcrumb = [];
        this.cargarCarpetas();
        this.archivos = [];
      }
      if (p === 'dashboard') this.cargarTodo();
      if (p === 'usuarios') this.cargarUsuarios();
    },

    loginUser() {
     api("../backend/login.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(this.login)
    })
      .then(r => r.json()).then(d => {
        if (d.ok) {
          this.user = {nombre: d.nombre, admin: d.admin, id: d.usuario_id};
          this.loginError = false;
          this.page = this.user.admin ? 'dashboard' : 'carpetas';
          this.cargarTodo();
          this.startHeartbeat();               // 👈 ARRANCAR heartbeat al loguearse
        } else {
          this.loginError = true;
        }
      });
    },


    logout() {
      api("../backend/logout.php").then(() => {
        this.stopHeartbeat();                 // 👈 DETENER heartbeat al salir
        this.user = null;
        this.carpetas = [];
        this.usuarios = [];
        this.archivos = [];
        this.usuarioSeleccionado = null;
        this.carpetaSeleccionada = null;
        this.carpetaPadre = null;
        this.breadcrumb = [];
        this.page = 'carpetas';
        this.menuAbierto = false;
      });
    },

    startHeartbeat() {
      // Un ping cada 5 minutos para mantener viva la sesión mientras la pestaña esté abierta
      if (this.heartbeatId) clearInterval(this.heartbeatId);
      this.heartbeatId = setInterval(() => {
        // Evitamos ruido si no hay usuario logueado
        if (!this.user) return;
        api("../backend/ping.php", { method: "POST" })
          .then(r => r.json())
          .then(d => {
            if (!d || d.expired) {
              // Expirada en el servidor
              this.stopHeartbeat();
              this.user = null;
              this.page = 'carpetas';
              alert("Tu sesión expiró por inactividad.");
            }
          })
          .catch(() => {}); // silencioso
      }, 5 * 60 * 1000);
    },
    
    stopHeartbeat() {
      if (this.heartbeatId) {
        clearInterval(this.heartbeatId);
        this.heartbeatId = null;
      }
    },

    cargarTodo() {
      if (this.user.admin) this.cargarUsuarios();
      this.carpetaPadre = null;
      this.breadcrumb = [];
      this.cargarCarpetas();
      this.cargarStats();
      this.cargarUltimosArchivos();
      this.usuarioSeleccionado = null;
      this.archivos = [];
    },

    cargarUsuarios() {
      fetch("../backend/usuarios.php")
        .then(r => r.json())
        .then(d => this.usuarios = d);
    },

    cargarCarpetas() {
      let params = '';
      if (this.carpetaPadre && this.carpetaPadre.id) params = '?id_padre=' + this.carpetaPadre.id;
      fetch("../backend/carpetas.php" + params)
        .then(r => r.json()).then(d => this.carpetas = d);
    },

    cargarStats() {
      fetch("../backend/archivos.php?stats=1")
        .then(r => r.json()).then(d => {
          this.archivosTotal = d.total || 0;
        });
    },

    cargarUltimosArchivos() {
      fetch("../backend/archivos.php?ultimos=1")
        .then(r => r.json()).then(d => {
          this.ultimosArchivos = d || [];
        });
    },

    crearUsuario() {
    api("../backend/usuarios.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(this.nuevoUsuario)
    })
    .then(r => r.json())
    .then(d => {
      if (!d.ok) { alert(d.msg || "No se pudo crear el usuario"); return; }
      this.showUserForm = false;
      this.cargarUsuarios();
      this.nuevoUsuario = { nombre: '', usuario: '', clave: '', es_admin: false };
    })
    .catch(() => alert("Error de red creando usuario"));
  },


    eliminarUsuario(u) {
      if (confirm("¿Eliminar usuario?"))
        fetch("../backend/usuarios.php?id=" + u.id, { method: "DELETE" })
          .then(() => this.cargarUsuarios());
    },
  abrirRenombrar(c) {
    this.renameCarpetaSel = c;
    this.renameCarpetaNombre = c.nombre;
    this.showRenameForm = true;
  },

  renombrarCarpeta() {
    if (!this.renameCarpetaSel) return;
    const nombre = (this.renameCarpetaNombre || '').trim();
    if (!nombre) { alert("Nombre inválido"); return; }

    fetch("../backend/carpetas.php", {
      method: "PATCH",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ id: this.renameCarpetaSel.id, nombre })
    })
    .then(r => r.json())
    .then(d => {
      if (!d.ok) { alert(d.msg || "No se pudo renombrar"); return; }
      this.showRenameForm = false;
      // refrescar vista de carpetas/archivos
      this.cargarCarpetas();
      if (this.carpetaSeleccionada) this.cargarArchivos();
    })
    .catch(() => alert("Error de red renombrando carpeta"));
  },

    crearCarpeta() {
      let data = Object.assign({}, this.nuevaCarpeta);
      if (this.carpetaPadre && this.carpetaPadre.id) data.id_padre = this.carpetaPadre.id;
      fetch("../backend/carpetas.php", {
        method: "POST",
        body: JSON.stringify(data)
      }).then(() => {
        this.showFolderForm = false;
        this.cargarCarpetas();
        this.nuevaCarpeta = { nombre: '' };
      });
    },

    async eliminarCarpeta(c) {
      if (!this.user || !this.user.admin || !c || !c.id || this.eliminandoCarpeta) return;
      const aviso = '¿Eliminar la carpeta "' + c.nombre + '" del sistema?\n\n' +
        'Se eliminarán todas sus subcarpetas y los registros de documentos de todos los usuarios, incluidos comentarios y estados de revisión.\n\n' +
        'Los archivos físicos permanecerán en el servidor. No se generará un backup adicional ni se podrán restaurar los registros desde el gestor.\n\n¿Desea continuar?';
      if (!confirm(aviso)) return;
      this.eliminandoCarpeta = true;
      try {
        const r = await api("../backend/carpetas.php?id=" + encodeURIComponent(c.id), { method: "DELETE" });
        const d = await r.json();
        if (!r.ok || !d.ok) throw new Error(d.msg || "No se pudo eliminar la carpeta.");
        const ids = new Set(d.ids_eliminados.map(String));
        const idx = this.breadcrumb.findIndex(item => ids.has(String(item.id)));
        if (idx !== -1) {
          this.breadcrumb = this.breadcrumb.slice(0, idx);
          this.carpetaPadre = this.breadcrumb[this.breadcrumb.length - 1] || null;
          this.carpetaSeleccionada = this.carpetaPadre;
          this.archivos = [];
        } else if (this.carpetaSeleccionada && ids.has(String(this.carpetaSeleccionada.id))) {
          this.carpetaSeleccionada = null;
          this.archivos = [];
        }
        this.cargarCarpetas();
        if (this.carpetaSeleccionada) this.cargarArchivos();
        this.cargarStats();
        this.cargarUltimosArchivos();
        alert(d.msg);
      } catch (e) {
        alert("No se pudo confirmar la eliminación. " + (e.message || "Compruebe la conexión y vuelva a cargar la página."));
        this.cargarCarpetas();
        if (this.carpetaSeleccionada) this.cargarArchivos();
      } finally {
        this.eliminandoCarpeta = false;
      }
    },

    seleccionarCarpeta(c) {
      // Agrega a breadcrumb si es nueva
      if (!this.breadcrumb.length || this.breadcrumb[this.breadcrumb.length-1].id !== c.id) {
        this.breadcrumb.push(c);
      }
      this.carpetaPadre = c;
      this.cargarCarpetas();
      this.carpetaSeleccionada = c;
      this.cargarArchivos();
      this.menuAbierto = false; // Cierra menú (móvil)
    },

    volverCarpetaIndex(idx) {
      this.breadcrumb = this.breadcrumb.slice(0, idx + 1);
      this.carpetaPadre = this.breadcrumb[this.breadcrumb.length - 1] || null;
      this.cargarCarpetas();
      this.carpetaSeleccionada = this.carpetaPadre;
      if (this.carpetaPadre) {
        this.cargarArchivos();
      } else {
        this.archivos = [];
        this.carpetaSeleccionada = null;
      }
      this.menuAbierto = false;
    },

    volverRaiz() {
      this.breadcrumb = [];
      this.carpetaPadre = null;
      this.cargarCarpetas();
      this.carpetaSeleccionada = null;
      this.archivos = [];
      this.menuAbierto = false;
    },

    verArchivosDe(u) {
      this.usuarioSeleccionado = u;
      this.page = 'carpetas';
      this.carpetaPadre = null;
      this.carpetaSeleccionada = null;
      this.breadcrumb = [];
      this.cargarCarpetas();
      this.archivos = [];
      this.menuAbierto = false;
    },

    cargarArchivos() {
      if (!this.carpetaSeleccionada) {
        this.archivos = [];
        return;
      }
      let params = `id_carpeta=${this.carpetaSeleccionada.id}`;
      if (this.user.admin && this.usuarioSeleccionado)
        params += `&id_usuario=${this.usuarioSeleccionado.id}`;
      fetch(`../backend/archivos.php?${params}`)
        .then(r => r.json()).then(d => this.archivos = d);
    },

    subirArchivo() {
      let form = new FormData();
      form.append("id_carpeta", this.carpetaSeleccionada.id);
      form.append("descripcion", this.descripcionArchivo);
      form.append("archivo", this.$refs.fileInput.files[0]);
      fetch("../backend/upload.php", { method: "POST", body: form })
        .then(() => {
          this.cargarArchivos();
          this.descripcionArchivo = '';
          this.$refs.fileInput.value = '';
        });
    },

    eliminarArchivo(a) {
      if (confirm("¿Eliminar archivo?")) {
        fetch(`../backend/archivos.php?id=${a.id}`, { method: "DELETE" })
          .then(() => this.cargarArchivos());
      }
    },

    revisarArchivo(a, estado) {
      fetch("../backend/revisar_archivo.php", {
        method: "POST",
        body: JSON.stringify({ id_archivo: a.id, estado: estado, comentario: a.comentario_admin })
      }).then(() => this.cargarArchivos());
    },

    guardarComentario(a) {
      fetch("../backend/revisar_archivo.php", {
        method: "POST",
        body: JSON.stringify({ id_archivo: a.id, estado: a.estado_revision, comentario: a.comentario_admin })
      }).then(() => this.cargarArchivos());
    },

    actualizarVista() {
      this.cargarCarpetas();
      if (this.carpetaSeleccionada) {
        this.cargarArchivos();
      }
      if (this.user && this.user.admin) {
        this.cargarUsuarios();
        this.cargarStats();
        this.cargarUltimosArchivos();
      }
    },

    // --- MENÚ HAMBURGUESA / OVERLAY --- //
    abrirMenu() {
      this.menuAbierto = true;
    },
    cerrarMenu() {
      this.menuAbierto = false;
    },
    toggleMenu() {
      this.menuAbierto = !this.menuAbierto;
    },
    handleClickOutsideMenu(e) {
      if (!this.menuAbierto) return;
      // Solo cerrar si está abierto y el click NO es en sidebar ni botón hamburguesa
      const sidebar = this.$el.querySelector('.sidebar');
      const menuBtn = this.$el.querySelector('.menu-btn');
      if (
        sidebar && !sidebar.contains(e.target) &&
        menuBtn && !menuBtn.contains(e.target)
      ) {
        this.menuAbierto = false;
      }
    },
    handleEscapeMenu(e) {
      if (this.menuAbierto && e.key === "Escape") this.menuAbierto = false;
    }
  },

  watch: {
    carpetaSeleccionada() {
      if (this.carpetaSeleccionada) this.cargarArchivos();
    },
    usuarioSeleccionado() {
      if (this.usuarioSeleccionado && this.carpetaSeleccionada)
        this.cargarArchivos();
    }
  },

  filters: {
    fecha(val) {
      if (!val) return '';
      return val.split(' ')[0].split('-').reverse().join('/');
    },
    fechaHora(val) {
      if (!val) return '';
      const d = val.split(' ');
      return d[0].split('-').reverse().join('/') + " " + (d[1]||'').slice(0,5);
    }
  }
});

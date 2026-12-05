{{-- Listas desplegables con buscador para todo Talento Humano.
     Convierte cada <select> en un desplegable ordenado: cuando tiene más de 5 opciones aparece un cuadro «Buscar…»
     que filtra sin importar tildes ni mayúsculas. El <select> original se conserva (oculto) para que el envío,
     las validaciones y los scripts existentes sigan funcionando igual.
     Para excluir uno: data-sin-filtro. Los <select multiple> con muchas opciones reciben un cuadro de búsqueda encima. --}}
@verbatim
<style>
    .th-sf-nativo { position: absolute !important; width: 1px !important; height: 1px !important; opacity: 0 !important; pointer-events: none !important; margin: 0 !important; padding: 0 !important; border: 0 !important; overflow: hidden; }
    .th-sf-btn { display: inline-flex; align-items: center; justify-content: space-between; gap: .5rem; text-align: left; cursor: pointer; max-width: 100%; vertical-align: middle; font-family: inherit; }
    .th-sf-btn.hidden, .th-sf-btn[hidden] { display: none; }
    .th-sf-btn:disabled { opacity: .6; cursor: not-allowed; }
    .th-sf-btn:focus-visible { outline: 2px solid #62E31D; outline-offset: 1px; }
    .th-sf-btn[data-invalido] { border-color: #f87171; }
    .th-sf-btn[data-vacio][data-requerido] .th-sf-txt { color: #94a3b8; }
    .th-sf-txt { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .th-sf-ico { flex: 0 0 auto; width: .8rem; height: .8rem; color: #64748b; transition: transform .15s; }
    .th-sf-btn[aria-expanded="true"] .th-sf-ico { transform: rotate(180deg); }
    .th-sf-panel { position: fixed; z-index: 9999; display: flex; flex-direction: column; overflow: hidden; background: #fff; border: 1px solid #cbd5e1; border-radius: .75rem; box-shadow: 0 10px 30px rgba(0, 26, 41, .18); font-size: .875rem; color: #1e293b; }
    .th-sf-cab { display: flex; flex-direction: column; gap: .35rem; padding: .5rem .5rem .25rem; }
    .th-sf-filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(7.5rem, 1fr)); gap: .35rem; }
    .th-sf-filtro { min-width: 0; padding: .3rem .45rem; border: 1px solid #cbd5e1; border-radius: .5rem; font: inherit; font-size: .75rem; background: #f8fafc; color: #334155; }
    .th-sf-filtro:focus { outline: none; border-color: #001A29; }
    .th-sf-filtro[data-activo] { background: #E9F5E1; border-color: #39A900; font-weight: 600; }
    .th-sf-buscar { padding: .4rem .65rem; border: 1px solid #cbd5e1; border-radius: .5rem; font: inherit; outline: none; background: #fff; }
    .th-sf-buscar:focus { border-color: #001A29; box-shadow: 0 0 0 2px rgba(98, 227, 29, .35); }
    .th-sf-lista { overflow-y: auto; list-style: none; margin: 0; padding: .25rem; }
    .th-sf-opc { padding: .4rem .65rem; border-radius: .5rem; cursor: pointer; }
    .th-sf-opc[data-activo] { background: #E9F5E1; }
    .th-sf-opc[aria-selected="true"] { font-weight: 700; color: #001A29; }
    .th-sf-opc[aria-disabled="true"] { color: #94a3b8; cursor: not-allowed; }
    .th-sf-grupo { padding: .45rem .65rem .15rem; font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
    .th-sf-vacio { padding: .7rem; color: #64748b; text-align: center; }
    .th-sf-multi { display: block; width: 100%; margin-bottom: .35rem; padding: .4rem .65rem; border: 1px solid #cbd5e1; border-radius: .5rem; font: inherit; font-size: .875rem; background: #fff; }
</style>
<script>
(function () {
    'use strict';
    if (window.__selectorFiltrable) return;
    window.__selectorFiltrable = true;

    var UMBRAL = 5; // con más opciones que esto aparece el buscador
    var norm = function (s) { return (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
    var pValor = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    var pIndice = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
    var abierto = null; // { sel, btn, panel, cerrar }

    function mejorable(sel) {
        return !sel._sf && !sel.hasAttribute('data-sin-filtro') && !(sel.size > 1);
    }

    function mejorarMultiple(sel) {
        sel._sf = true;
        if (sel.options.length <= 8) return;
        var q = document.createElement('input');
        q.type = 'search'; q.className = 'th-sf-multi'; q.placeholder = 'Buscar…'; q.autocomplete = 'off';
        q.setAttribute('aria-label', 'Buscar en la lista');
        q.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
        q.addEventListener('input', function () {
            var t = norm(q.value);
            Array.prototype.forEach.call(sel.options, function (o) { o.hidden = t !== '' && norm(o.textContent).indexOf(t) === -1; });
        });
        sel.parentNode.insertBefore(q, sel);
    }

    function mejorar(sel) {
        if (sel.multiple) return mejorarMultiple(sel);
        var ancho = sel.offsetWidth;
        var btn = document.createElement('button');
        var txt = document.createElement('span');
        txt.className = 'th-sf-txt';
        btn.type = 'button';
        btn.setAttribute('aria-haspopup', 'listbox');
        btn.setAttribute('aria-expanded', 'false');
        btn.innerHTML = '<svg class="th-sf-ico" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg>';
        btn.insertBefore(txt, btn.firstChild);
        if (ancho > 0) btn.style.minWidth = 'min(' + ancho + 'px, 100%)';
        sel._sf = btn;

        var claseNativa = function () { return Array.prototype.filter.call(sel.classList, function (c) { return c !== 'th-sf-nativo'; }).join(' '); };
        var etiqueta = function () {
            var n = sel.getAttribute('aria-label');
            if (!n && sel.id) { var l = document.querySelector('label[for="' + sel.id + '"]'); if (l) n = l.textContent.replace('*', '').trim(); }
            if (!n) { var env = sel.closest('label'); if (env) { var c = env.cloneNode(true); Array.prototype.forEach.call(c.querySelectorAll('button, select, svg'), function (x) { x.remove(); }); n = c.textContent.replace(/\s+/g, ' ').replace('*', '').trim(); } }
            if (n) btn.setAttribute('aria-label', n);
        };
        var refrescar = function () {
            var o = sel.options[pIndice.get.call(sel)];
            var t = o ? o.textContent.trim() : '';
            txt.textContent = t || ' ';
            if (pValor.get.call(sel) === '') btn.setAttribute('data-vacio', ''); else btn.removeAttribute('data-vacio');
            if (sel.hasAttribute('data-obligatorio') || sel.required) btn.setAttribute('data-requerido', ''); else btn.removeAttribute('data-requerido');
            btn.disabled = sel.disabled;
            var c = claseNativa() + ' th-sf-btn';
            if (btn.className !== c) btn.className = c;
            etiqueta();
        };
        refrescar();

        sel.parentNode.insertBefore(btn, sel.nextSibling);
        sel.classList.add('th-sf-nativo');
        sel.tabIndex = -1;
        sel.setAttribute('aria-hidden', 'true');

        // El valor se puede cambiar por código (select.value = ...): se refleja en el botón
        Object.defineProperty(sel, 'value', { configurable: true, get: function () { return pValor.get.call(sel); }, set: function (v) { pValor.set.call(sel, v); refrescar(); } });
        Object.defineProperty(sel, 'selectedIndex', { configurable: true, get: function () { return pIndice.get.call(sel); }, set: function (v) { pIndice.set.call(sel, v); refrescar(); } });

        new MutationObserver(refrescar).observe(sel, { attributes: true, attributeFilter: ['disabled', 'class', 'hidden', 'selected', 'label', 'aria-label', 'data-obligatorio', 'required'], childList: true, subtree: true, characterData: true });
        sel.addEventListener('change', function () { btn.removeAttribute('data-invalido'); refrescar(); });
        sel.addEventListener('sf-refrescar', refrescar);
        sel.addEventListener('focus', function () { btn.focus(); });
        sel.addEventListener('invalid', function (e) { e.preventDefault(); btn.setAttribute('data-invalido', ''); btn.focus(); });

        btn.addEventListener('click', function () { if (abierto && abierto.sel === sel) cerrar(); else abrir(sel, btn); });
        btn.addEventListener('keydown', function (e) {
            if (abierto && abierto.sel === sel) return teclas(e);
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') { e.preventDefault(); abrir(sel, btn); }
        });
    }

    function cerrar(devolverFoco) {
        if (!abierto) return;
        var a = abierto; abierto = null;
        a.panel.remove();
        a.btn.setAttribute('aria-expanded', 'false');
        document.removeEventListener('mousedown', fuera, true);
        window.removeEventListener('resize', reposicionar);
        window.removeEventListener('scroll', reposicionar, true);
        if (devolverFoco !== false) a.btn.focus();
    }
    function fuera(e) { if (abierto && !abierto.panel.contains(e.target) && !abierto.btn.contains(e.target)) cerrar(false); }
    function reposicionar() {
        if (!abierto) return;
        var b = abierto.btn.getBoundingClientRect(), p = abierto.panel, lista = abierto.lista;
        if (b.bottom < 0 || b.top > innerHeight) return cerrar(false);
        var ancho = Math.min(Math.max(b.width, 240), innerWidth - 16);
        var izq = Math.max(8, Math.min(b.left, innerWidth - ancho - 8));
        var abajo = innerHeight - b.bottom - 12, arriba = b.top - 12;
        var sube = abajo < 220 && arriba > abajo;
        var libre = Math.max(140, sube ? arriba : abajo);
        var extra = abierto.cab.children.length ? abierto.cab.offsetHeight + 16 : 8;
        lista.style.maxHeight = Math.min(320, libre - extra) + 'px';
        p.style.width = ancho + 'px';
        p.style.left = izq + 'px';
        if (sube) { p.style.top = 'auto'; p.style.bottom = (innerHeight - b.top + 4) + 'px'; }
        else { p.style.bottom = 'auto'; p.style.top = (b.bottom + 4) + 'px'; }
    }

    function abrir(sel, btn) {
        cerrar(false);
        var conBusqueda = sel.options.length > UMBRAL;
        var panel = document.createElement('div');
        panel.className = 'th-sf-panel';
        var buscar = null;
        var cab = document.createElement('div');
        cab.className = 'th-sf-cab';
        var filtros = construirFiltros(sel);
        if (filtros) cab.appendChild(filtros);
        if (conBusqueda) {
            buscar = document.createElement('input');
            buscar.type = 'search'; buscar.className = 'th-sf-buscar'; buscar.placeholder = 'Buscar…'; buscar.autocomplete = 'off';
            buscar.setAttribute('aria-label', 'Buscar en la lista');
            cab.appendChild(buscar);
        }
        if (cab.children.length) panel.appendChild(cab);
        var lista = document.createElement('ul');
        lista.className = 'th-sf-lista'; lista.setAttribute('role', 'listbox');
        panel.appendChild(lista);
        (btn.closest('dialog') || document.body).appendChild(panel);
        btn.setAttribute('aria-expanded', 'true');
        abierto = { sel: sel, btn: btn, panel: panel, lista: lista, cab: cab, buscador: !!buscar, activo: -1 };

        pintar('');
        reposicionar();
        document.addEventListener('mousedown', fuera, true);
        window.addEventListener('resize', reposicionar);
        window.addEventListener('scroll', reposicionar, true);

        panel.addEventListener('keydown', teclas);
        if (buscar) buscar.addEventListener('input', function () { pintar(buscar.value); });
        lista.addEventListener('mousedown', function (e) { e.preventDefault(); });
        lista.addEventListener('click', function (e) {
            var li = e.target.closest('.th-sf-opc');
            if (li) elegir(+li.dataset.i);
        });
        lista.addEventListener('mousemove', function (e) {
            var li = e.target.closest('.th-sf-opc');
            if (li && li.getAttribute('aria-disabled') !== 'true') marcar(li, false);
        });
        (buscar || btn).focus();
    }

    // Filtros por categoría: <select data-filtros="area:Área,nivel:Nivel"> y cada <option data-f-area="…" data-f-nivel="…">
    function construirFiltros(sel) {
        var spec = sel.getAttribute('data-filtros');
        if (!spec) return null;
        sel._sfFiltros = sel._sfFiltros || {};
        var caja = document.createElement('div');
        caja.className = 'th-sf-filtros';
        spec.split(',').forEach(function (par) {
            var i = par.indexOf(':'), clave = par.slice(0, i).trim(), etiqueta = par.slice(i + 1).trim();
            var valores = {};
            Array.prototype.forEach.call(sel.options, function (o) { var v = o.getAttribute('data-f-' + clave); if (v) valores[v] = 1; });
            var lista = Object.keys(valores).sort(function (a, b) { return a.localeCompare(b, 'es'); });
            if (lista.length < 2) return;
            var f = document.createElement('select');
            f.className = 'th-sf-filtro'; f.setAttribute('data-sin-filtro', ''); f.setAttribute('aria-label', 'Filtrar por ' + etiqueta.toLowerCase());
            f.innerHTML = '<option value="">' + etiqueta + ': todos</option>';
            lista.forEach(function (v) { var op = document.createElement('option'); op.value = v; op.textContent = v; f.appendChild(op); });
            f.value = sel._sfFiltros[clave] || '';
            if (f.value) f.setAttribute('data-activo', '');
            f.addEventListener('change', function () {
                sel._sfFiltros[clave] = f.value;
                if (f.value) f.setAttribute('data-activo', ''); else f.removeAttribute('data-activo');
                var q = abierto && abierto.panel.querySelector('.th-sf-buscar');
                pintar(q ? q.value : '');
                reposicionar();
            });
            caja.appendChild(f);
        });
        return caja.children.length ? caja : null;
    }

    function pintar(consulta) {
        var a = abierto; if (!a) return;
        var q = norm(consulta.trim());
        var hayFiltro = Object.keys(a.sel._sfFiltros || {}).some(function (k) { return a.sel._sfFiltros[k] !== ''; });
        a.lista.innerHTML = '';
        var hay = false;
        var item = function (o) {
            var li = document.createElement('li');
            li.className = 'th-sf-opc'; li.setAttribute('role', 'option');
            li.dataset.i = o.index;
            li.textContent = o.textContent.trim() || ' ';
            li.setAttribute('aria-selected', o.index === a.sel.selectedIndex ? 'true' : 'false');
            if (o.disabled) li.setAttribute('aria-disabled', 'true');
            return li;
        };
        var coincide = function (o, grupo) {
            if (o.hidden) return false;
            if (q === '' && !hayFiltro) return true;
            if (o.value === '') return false;
            if (q === '') {
                var f0 = a.sel._sfFiltros || {};
                for (var k0 in f0) { if (f0[k0] !== '' && o.getAttribute('data-f-' + k0) !== f0[k0]) return false; }
                return true;
            }
            var fs = a.sel._sfFiltros || {};
            for (var k in fs) { if (fs[k] !== '' && o.getAttribute('data-f-' + k) !== fs[k]) return false; }
            return norm(o.textContent).indexOf(q) !== -1 || (grupo && norm(grupo.label).indexOf(q) !== -1);
        };
        Array.prototype.forEach.call(a.sel.children, function (nodo) {
            if (nodo.tagName === 'OPTGROUP') {
                var hijos = Array.prototype.filter.call(nodo.children, function (o) { return coincide(o, nodo); });
                if (!hijos.length) return;
                var g = document.createElement('li');
                g.className = 'th-sf-grupo'; g.setAttribute('role', 'presentation'); g.textContent = nodo.label;
                a.lista.appendChild(g);
                hijos.forEach(function (o) { a.lista.appendChild(item(o)); });
                hay = true;
            } else if (nodo.tagName === 'OPTION' && coincide(nodo, null)) {
                a.lista.appendChild(item(nodo)); hay = true;
            }
        });
        if (!hay) {
            var v = document.createElement('li');
            v.className = 'th-sf-vacio'; v.textContent = 'Sin resultados'; v.setAttribute('role', 'presentation');
            a.lista.appendChild(v);
        }
        var inicial = a.lista.querySelector('.th-sf-opc[aria-selected="true"]:not([aria-disabled])') || a.lista.querySelector('.th-sf-opc:not([aria-disabled])');
        if (q !== '') inicial = a.lista.querySelector('.th-sf-opc:not([aria-disabled])');
        if (inicial) marcar(inicial, true);
    }

    function marcar(li, desplazar) {
        var a = abierto; if (!a) return;
        var prev = a.lista.querySelector('[data-activo]');
        if (prev) prev.removeAttribute('data-activo');
        li.setAttribute('data-activo', '');
        if (desplazar) li.scrollIntoView({ block: 'nearest' });
    }

    function elegir(i) {
        var a = abierto; if (!a) return;
        var o = a.sel.options[i];
        if (!o || o.disabled) return;
        var cambio = a.sel.selectedIndex !== i;
        a.sel.selectedIndex = i;
        var sel = a.sel;
        cerrar();
        if (cambio) {
            sel.dispatchEvent(new Event('input', { bubbles: true }));
            sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function teclas(e) {
        var a = abierto; if (!a) return;
        var items = Array.prototype.slice.call(a.lista.querySelectorAll('.th-sf-opc:not([aria-disabled])'));
        if (e.target.classList && e.target.classList.contains('th-sf-filtro') && e.key !== 'Escape') return;
        var act = a.lista.querySelector('[data-activo]');
        var pos = items.indexOf(act);
        if (e.key === 'ArrowDown') { e.preventDefault(); if (items.length) marcar(items[Math.min(pos + 1, items.length - 1)], true); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); if (items.length) marcar(items[Math.max(pos - 1, 0)], true); }
        else if (e.key === 'Home' && !a.buscador) { e.preventDefault(); if (items.length) marcar(items[0], true); }
        else if (e.key === 'End' && !a.buscador) { e.preventDefault(); if (items.length) marcar(items[items.length - 1], true); }
        else if (e.key === 'Enter') { e.preventDefault(); if (act) elegir(+act.dataset.i); }
        else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cerrar(); }
        else if (e.key === 'Tab') { cerrar(false); }
    }

    function revisar(raiz) {
        if (!raiz || raiz.nodeType !== 1) return;
        if (raiz.tagName === 'SELECT') { if (mejorable(raiz)) mejorar(raiz); return; }
        Array.prototype.forEach.call(raiz.querySelectorAll('select'), function (s) { if (mejorable(s)) mejorar(s); });
    }

    revisar(document.body);
    new MutationObserver(function (cambios) {
        cambios.forEach(function (c) {
            Array.prototype.forEach.call(c.addedNodes, revisar);
        });
        if (abierto && !document.body.contains(abierto.sel)) cerrar(false);
    }).observe(document.body, { childList: true, subtree: true });

    document.addEventListener('reset', function (e) {
        setTimeout(function () {
            Array.prototype.forEach.call(e.target.querySelectorAll('select'), function (s) { s.dispatchEvent(new Event('sf-refrescar')); });
        }, 0);
    });
})();
</script>
@endverbatim

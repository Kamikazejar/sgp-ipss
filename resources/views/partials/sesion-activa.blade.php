{{--
    Sesión activa (RNF_02: se cierra tras config('session.lifetime') minutos sin actividad, 30 como máximo).

    1. Mientras la persona escribe, hace clic o se desplaza, avisa al servidor (ruta session.keep-alive)
       como mucho una vez por minuto: así no pierde un formulario largo que tarda en llenar. Escribir
       no envía nada por sí solo, por eso hace falta este aviso.
    2. Si no hay actividad, 2 minutos antes de cerrar muestra una ventana con la cuenta regresiva y el
       botón "Seguir conectado".
    3. Al llegar a cero va a session.expired: el inicio de sesión con el aviso de inactividad.

    Las pestañas comparten el último contacto con el servidor (localStorage): la actividad en una
    mantiene abiertas las demás. Debe cargarse antes que el script de Livewire (que inicia Alpine).
    Si Livewire trae la página sin recargarla (al iniciar sesión), Alpine y Livewire ya partieron
    y no repiten sus eventos de inicio: entonces se registra de inmediato.
--}}
@auth
    <script>
        (() => {
            const duracion = @js(config('session.lifetime')) * 60;   // segundos sin actividad hasta cerrar
            const intervalo = Math.min(60, duracion / 3);              // como mucho un aviso al servidor por minuto
            const anticipacion = Math.min(120, duracion / 2);          // la ventana aparece 2 minutos antes
            const margen = 5;                                          // segundos de holgura antes de ir al aviso
            const urlMantener = @js(route('session.keep-alive'));
            const urlExpirada = @js(route('session.expired'));
            const clave = 'sgp-sesion-ultimo-contacto';
            let contactoLocal = Date.now();

            const registrarContacto = () => {
                contactoLocal = Date.now();
                try { localStorage.setItem(clave, String(contactoLocal)); } catch (e) {}
            };

            const ultimoContacto = () => {
                let compartido = 0;
                try { compartido = Number(localStorage.getItem(clave)) || 0; } catch (e) {}
                return Math.max(contactoLocal, compartido);
            };

            const alIniciar = (evento, global, registrar) => window[global]
                ? registrar()
                : document.addEventListener(evento, registrar, { once: true });

            // Cada respuesta de Livewire también renueva la sesión en el servidor.
            alIniciar('livewire:init', 'Livewire', () => {
                Livewire.hook('request', ({ succeed }) => succeed(() => registrarContacto()));
            });

            alIniciar('alpine:init', 'Alpine', () => {
                Alpine.data('sesionActiva', () => ({
                    visible: false,
                    restante: duracion,
                    actividad: false,
                    enviando: false,
                    reintentarDesde: 0,
                    reloj: null,
                    eventos: ['keydown', 'input', 'change', 'pointerdown', 'touchstart', 'scroll'],

                    init() {
                        registrarContacto(); // el servidor acaba de entregar esta página
                        this.alActuar = () => { if (! this.visible) this.actividad = true; };
                        this.eventos.forEach((e) => document.addEventListener(e, this.alActuar, { capture: true, passive: true }));
                        this.reloj = setInterval(() => this.revisar(), 1000);
                    },

                    destroy() {
                        clearInterval(this.reloj);
                        this.eventos.forEach((e) => document.removeEventListener(e, this.alActuar, { capture: true }));
                    },

                    revisar() {
                        const transcurrido = (Date.now() - ultimoContacto()) / 1000;

                        if (this.actividad && transcurrido >= intervalo && Date.now() >= this.reintentarDesde) {
                            this.mantener();
                        }

                        this.restante = Math.ceil(duracion - transcurrido);

                        if (this.restante <= -margen) {
                            clearInterval(this.reloj);
                            window.location.href = urlExpirada;
                            return;
                        }

                        const mostrar = this.restante <= anticipacion;
                        if (mostrar && ! this.visible) {
                            this.$nextTick(() => this.$refs.seguir.focus());
                        }
                        this.visible = mostrar;
                    },

                    async mantener() {
                        if (this.enviando) return;
                        this.enviando = true;
                        this.actividad = false;

                        try {
                            const respuesta = await fetch(urlMantener, {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                credentials: 'same-origin',
                                redirect: 'manual',
                                cache: 'no-store',
                            });

                            if (respuesta.status === 204) {
                                registrarContacto();
                                this.visible = false;
                            } else if (respuesta.status === 401 || respuesta.status === 419 || respuesta.type === 'opaqueredirect') {
                                // La sesión ya se cerró (o la cuenta se desactivó): al inicio de sesión.
                                window.location.href = urlExpirada;
                            } else {
                                this.reintentar();
                            }
                        } catch (e) {
                            this.reintentar(); // sin conexión: se vuelve a intentar en 15 segundos
                        } finally {
                            this.enviando = false;
                        }
                    },

                    reintentar() {
                        this.actividad = true;
                        this.reintentarDesde = Date.now() + 15000;
                    },

                    get cuenta() {
                        const s = Math.max(0, this.restante);
                        return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
                    },
                }));
            });
        })();
    </script>

    <div x-data="sesionActiva" x-show="visible" x-cloak class="sgp-aviso-sesion"
         role="alertdialog" aria-modal="true" aria-labelledby="sgp-aviso-sesion-titulo" aria-describedby="sgp-aviso-sesion-texto">
        <div class="sgp-aviso-sesion-caja sgp-ventana">
            <h3 id="sgp-aviso-sesion-titulo">¿Sigues ahí?</h3>
            <p id="sgp-aviso-sesion-texto" class="sgp-ventana-descripcion">
                Tu sesión se cerrará en <strong x-text="cuenta"></strong> por inactividad.
                Si se cierra, tendrás que ingresar de nuevo y se perderá lo que no hayas guardado.
            </p>
            <div class="sgp-ventana-acciones">
                <button type="button" class="sgp-primary-button" x-ref="seguir" x-on:click="mantener()"
                        x-bind:disabled="enviando">Seguir conectado</button>
            </div>
        </div>
    </div>
@endauth

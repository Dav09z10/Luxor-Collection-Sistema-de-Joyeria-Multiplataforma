import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  BackHandler,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
  Platform,
} from 'react-native';
import type { ScrollViewInstance } from 'react-native';
import PanelAdministrador from './PanelAdministrador';
import PanelRepartidor from './PanelRepartidor';
import * as ImagePicker from 'expo-image-picker';
import {
  cerrarSesionBackend,
  obtenerRastreoOrdenBackend,
  iniciarSesionBackend,
  listarOrdenesCliente,
  registrarClienteBackend,
} from './servicioBackend';
import type { EventoRastreoBackend, OrdenCliente, SesionCliente } from './servicioBackend';
import type { ImagePickerAsset } from 'expo-image-picker';
import { emailValido } from './validacionesCompra';
import { OFFLINE_ORDERS_KEY, readLocalData } from './almacenLocal';
import { guardarFacturaPdf } from './archivoFactura';

type PedidoOffline = {
  codigoPedido: string;
  total: number;
  fecha: string;
};

type Props = {
  sesion: SesionCliente | null;
  alIniciarSesion: (sesion: SesionCliente) => Promise<void>;
  alCerrarSesion: () => Promise<void>;
};

export default function CuentaCliente({ sesion, alIniciarSesion, alCerrarSesion }: Props) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [nombre, setNombre] = useState('');
  const [tipoDocumento, setTipoDocumento] = useState<'CC' | 'CE' | 'PA' | 'NIT'>('CC');
  const [numeroDocumento, setNumeroDocumento] = useState('');
  const [documento, setDocumento] = useState<ImagePickerAsset | null>(null);
  const [registrando, setRegistrando] = useState(false);
  const [ordenes, setOrdenes] = useState<OrdenCliente[]>([]);
  const [ordenRastreadaId, setOrdenRastreadaId] = useState<number | null>(null);
  const [eventosRastreo, setEventosRastreo] = useState<EventoRastreoBackend[]>([]);
  const [cargandoRastreo, setCargandoRastreo] = useState(false);
  const [errorRastreo, setErrorRastreo] = useState('');
  const [descargandoFacturaId, setDescargandoFacturaId] = useState<number | null>(null);
  const [errorFactura, setErrorFactura] = useState('');
  const [errorFacturaId, setErrorFacturaId] = useState<number | null>(null);
  const [pedidosOffline, setPedidosOffline] = useState<PedidoOffline[]>([]);
  const [errorOffline, setErrorOffline] = useState('');
  const [cargando, setCargando] = useState(false);
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');
  const [panelOperativo, setPanelOperativo] = useState<'admin' | 'repartidor' | null>(null);
  const scrollRef = useRef<ScrollViewInstance>(null);

  function desplazarFormularioAlFinal() {
    setTimeout(() => scrollRef.current?.scrollToEnd({ animated: true }), 250);
  }

  useEffect(() => {
    let vigente = true;
    readLocalData<PedidoOffline[]>(OFFLINE_ORDERS_KEY)
      .then((pedidos) => {
        if (vigente) setPedidosOffline(pedidos || []);
      })
      .catch((fallo: unknown) => {
        if (vigente) setErrorOffline(fallo instanceof Error ? fallo.message : 'No se pudieron leer los pedidos locales.');
      });
    return () => { vigente = false; };
  }, []);

  useEffect(() => {
    let vigente = true;
    if (!sesion || sesion.rol !== 'cliente') {
      setOrdenes([]);
      return () => { vigente = false; };
    }

    setCargando(true);
    setError('');
    listarOrdenesCliente()
      .then((resultado) => {
        if (vigente) setOrdenes(resultado);
      })
      .catch((fallo: unknown) => {
        if (vigente) setError(fallo instanceof Error ? fallo.message : 'No se pudieron cargar tus pedidos.');
      })
      .finally(() => {
        if (vigente) setCargando(false);
      });

    return () => { vigente = false; };
  }, [sesion?.id]);

  useEffect(() => {
    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      if (!sesion && registrando) {
        setRegistrando(false);
        setError('');
        return true;
      }
      return false;
    });
    return () => subscription.remove();
  }, [registrando, sesion]);

  async function enviarLogin() {
    if (!emailValido(email)) {
      setError('Ingresa un correo electrónico válido.');
      return;
    }
    setCargando(true);
    setError('');
    setMensaje('');
    try {
      const usuario = await iniciarSesionBackend(email.trim(), password);
      await alIniciarSesion(usuario);
      setPassword('');
      setMensaje('Sesión iniciada correctamente.');
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo iniciar sesión.');
    } finally {
      setCargando(false);
    }
  }

  async function seleccionarDocumento() {
    setError('');
    try {
      const permiso = await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!permiso.granted) {
        setError('Se requiere permiso para seleccionar la imagen del documento.');
        return;
      }
      const resultado = await ImagePicker.launchImageLibraryAsync({
        mediaTypes: ImagePicker.MediaTypeOptions.Images,
        allowsEditing: false,
        quality: 1,
      });
      if (!resultado.canceled && resultado.assets[0]) setDocumento(resultado.assets[0]);
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo seleccionar la imagen.');
    }
  }

  async function enviarRegistro() {
    if (!nombre.trim() || !email.trim() || !password || !numeroDocumento.trim() || !documento) {
      setError('Completa todos los campos y selecciona una imagen legible de tu documento.');
      return;
    }
    if (!emailValido(email)) {
      setError('Ingresa un correo electrónico válido.');
      return;
    }
    if (password.length < 8) {
      setError('La contraseña debe tener al menos 8 caracteres.');
      return;
    }
    setCargando(true);
    setError('');
    setMensaje('');
    try {
      const mimeType = documento.mimeType || documento.file?.type || (
        documento.fileName?.toLowerCase().endsWith('.png') ? 'image/png' : 'image/jpeg'
      );
      if (mimeType !== 'image/jpeg' && mimeType !== 'image/png') {
        throw new Error('Selecciona el documento como imagen JPG o PNG para que el servidor pueda leerlo.');
      }
      const nombreArchivo = `documento-identidad.${mimeType === 'image/png' ? 'png' : 'jpg'}`;
      let archivo: Blob | { uri: string; name: string; type: string };
      if (Platform.OS === 'web') {
        archivo = documento.file || await fetch(documento.uri).then((response) => {
          if (!response.ok) throw new Error('No se pudo leer la imagen seleccionada.');
          return response.blob();
        });
      } else {
        archivo = { uri: documento.uri, name: nombreArchivo, type: mimeType };
      }
      const usuario = await registrarClienteBackend({
        nombre: nombre.trim(),
        email: email.trim(),
        password,
        tipoDocumento,
        numeroDocumento: numeroDocumento.trim(),
        documento: archivo,
        nombreArchivo,
      });
      await alIniciarSesion(usuario);
      setPassword('');
      setMensaje('Cuenta creada y sesión iniciada.');
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo crear la cuenta.');
    } finally {
      setCargando(false);
    }
  }

  async function salir() {
    setCargando(true);
    setError('');
    setMensaje('');
    let falloServidor: string | null = null;
    try {
      await cerrarSesionBackend();
    } catch (fallo) {
      falloServidor = fallo instanceof Error ? fallo.message : 'El servidor no confirmó el cierre.';
    }

    try {
      await alCerrarSesion();
    } catch (fallo) {
      setError(fallo instanceof Error ? `No se pudo limpiar la sesión local: ${fallo.message}` : 'No se pudo limpiar la sesión local.');
      setCargando(false);
      return;
    }
    if (falloServidor) {
      setError(`Se cerró la sesión en este dispositivo, pero el servidor no confirmó el cierre: ${falloServidor}`);
    }
    setCargando(false);
  }

  async function verSeguimiento(orden: OrdenCliente) {
    if (ordenRastreadaId === orden.id) {
      setOrdenRastreadaId(null);
      setEventosRastreo([]);
      setErrorRastreo('');
      return;
    }
    setOrdenRastreadaId(orden.id);
    setEventosRastreo([]);
    setErrorRastreo('');
    setCargandoRastreo(true);
    try {
      setEventosRastreo(await obtenerRastreoOrdenBackend(orden.id));
    } catch (fallo) {
      setErrorRastreo(fallo instanceof Error ? fallo.message : 'No se pudo consultar el seguimiento del pedido.');
    } finally {
      setCargandoRastreo(false);
    }
  }

  async function descargarFactura(orden: OrdenCliente) {
    setDescargandoFacturaId(orden.id);
    setErrorFacturaId(null);
    setErrorFactura('');
    try {
      await guardarFacturaPdf(orden.id, orden.numero_orden || `ORD-${orden.id}`);
    } catch (fallo) {
      setErrorFacturaId(orden.id);
      setErrorFactura(fallo instanceof Error ? fallo.message : 'No se pudo descargar la factura PDF.');
    } finally {
      setDescargandoFacturaId(null);
    }
  }

  if (sesion?.rol === 'admin' && panelOperativo === 'admin') {
    return <PanelAdministrador alVolver={() => setPanelOperativo(null)} />;
  }
  if (sesion?.rol === 'repartidor' && panelOperativo === 'repartidor') {
    return <PanelRepartidor alVolver={() => setPanelOperativo(null)} />;
  }

  return (
    <ScrollView
      ref={scrollRef}
      style={styles.container}
      contentContainerStyle={styles.contenido}
      keyboardShouldPersistTaps="handled"
      keyboardDismissMode="on-drag"
    >
      <Text style={styles.titulo}>Mi cuenta</Text>
      <Text style={styles.subtitulo}>Accede a tus pedidos y a tu información de cliente.</Text>

      {sesion ? (
        <>
          <View style={styles.tarjeta}>
            <Text style={styles.nombre}>{sesion.nombre}</Text>
            <Text style={styles.detalle}>{sesion.email}</Text>
            <Text style={styles.rol}>{sesion.rol}</Text>
            <Pressable style={styles.botonSecundario} onPress={salir} disabled={cargando}>
              <Text style={styles.textoBotonSecundario}>Cerrar sesión</Text>
            </Pressable>
          </View>

          {sesion.rol === 'cliente' ? (
            <>
              <Text style={styles.encabezadoSeccion}>Mis pedidos</Text>
              {cargando && <ActivityIndicator color="#B8893E" />}
              {!cargando && !error && ordenes.length === 0 && (
                <Text style={styles.vacio}>Todavía no tienes pedidos registrados.</Text>
              )}
              {ordenes.map((orden) => (
                <View key={`${orden.id}-${orden.producto_id}`} style={styles.tarjetaPedido}>
                  <Text style={styles.pedidoTitulo}>{orden.numero_orden || `Pedido ${orden.id}`}</Text>
                  <Text style={styles.detalle}>Estado: {orden.estado || 'Pendiente'}</Text>
                  {!!orden.estado_pago && (
                    <Text style={styles.detalle}>
                      Pago: {orden.estado_pago}
                      {['tarjeta', 'pse'].includes((orden.metodo_pago || '').toLowerCase()) ? ' (simulado)' : ''}
                    </Text>
                  )}
                  <Text style={styles.detalle}>Total: {formatearPrecio(orden.total)}</Text>
                  <Text style={styles.detalle}>{orden.fecha_creacion || orden.creado_en || ''}</Text>
                  {!!orden.guia_transporte && <Text style={styles.detalle}>Guía: {orden.guia_transporte}</Text>}
                  {!!orden.fecha_entrega_estimada && <Text style={styles.detalle}>Entrega estimada: {orden.fecha_entrega_estimada}</Text>}
                  <View style={styles.accionesPedido}>
                    <Pressable style={styles.botonAccionPedido} onPress={() => void verSeguimiento(orden)}>
                      <Text style={styles.textoAccionPedido}>
                        {ordenRastreadaId === orden.id ? 'Ocultar seguimiento' : 'Ver estado del envío'}
                      </Text>
                    </Pressable>
                    <Pressable
                      style={[styles.botonAccionPedido, descargandoFacturaId === orden.id && styles.botonDeshabilitado]}
                      onPress={() => void descargarFactura(orden)}
                      disabled={descargandoFacturaId === orden.id}
                    >
                      <Text style={styles.textoAccionPedido}>
                        {descargandoFacturaId === orden.id ? 'Preparando PDF…' : 'Factura PDF'}
                      </Text>
                    </Pressable>
                  </View>
                  {ordenRastreadaId === orden.id && (
                    <View style={styles.panelRastreo}>
                      {!!orden.guia_transporte && <Text style={styles.detalle}>Número de guía: {orden.guia_transporte}</Text>}
                      {!!orden.prioridad_envio && <Text style={styles.detalle}>Envío: {orden.prioridad_envio}</Text>}
                      {cargandoRastreo && <ActivityIndicator color="#B8893E" />}
                      {!!errorRastreo && <Text style={styles.error}>{errorRastreo}</Text>}
                      {!cargandoRastreo && !errorRastreo && eventosRastreo.length === 0 && (
                        <Text style={styles.detalle}>Todavía no hay movimientos de seguimiento registrados.</Text>
                      )}
                      {eventosRastreo.map((evento) => (
                        <View key={evento.id} style={styles.eventoRastreo}>
                          <Text style={styles.estadoRastreo}>{evento.estado.replace(/_/g, ' ').toUpperCase()}</Text>
                          <Text style={styles.detalle}>{evento.descripcion}</Text>
                          <Text style={styles.fechaRastreo}>
                            {new Date(evento.fecha).toLocaleString('es-CO')}
                          </Text>
                        </View>
                      ))}
                    </View>
                  )}
                  {!!errorFactura && errorFacturaId === orden.id && (
                    <Text style={styles.error}>{errorFactura}</Text>
                  )}
                </View>
              ))}
            </>
          ) : (
            <View style={styles.tarjeta}>
              <Text style={styles.encabezadoSeccion}>
                {sesion.rol === 'admin' ? 'Panel administrativo' : sesion.rol === 'repartidor' ? 'Panel de repartidor' : 'Acceso de cuenta'}
              </Text>
              <Text style={styles.detalle}>
                {sesion.rol === 'admin'
                  ? 'Consulta indicadores, actualiza pedidos y administra el catálogo conectado al backend.'
                  : sesion.rol === 'repartidor'
                    ? 'Consulta tus entregas, completa la revisión de calidad y registra evidencia en el servidor.'
                    : 'Tu cuenta está autenticada.'}
              </Text>
              {sesion.rol === 'admin' && (
                <Pressable style={styles.botonPrimario} onPress={() => setPanelOperativo('admin')}>
                  <Text style={styles.textoBotonPrimario}>Abrir panel administrador</Text>
                </Pressable>
              )}
              {sesion.rol === 'repartidor' && (
                <Pressable style={styles.botonPrimario} onPress={() => setPanelOperativo('repartidor')}>
                  <Text style={styles.textoBotonPrimario}>Abrir panel repartidor</Text>
                </Pressable>
              )}
            </View>
          )}
        </>
      ) : (
        <View style={styles.tarjeta}>
          <Text style={styles.encabezadoSeccion}>{registrando ? 'Crear cuenta de cliente' : 'Iniciar sesión'}</Text>
          {registrando && (
            <>
              <Text style={styles.etiqueta}>Nombre completo</Text>
              <TextInput style={styles.input} value={nombre} onChangeText={setNombre} placeholder="Tu nombre" placeholderTextColor="#8A8A8A" />
            </>
          )}
          <Text style={styles.etiqueta}>Correo electrónico</Text>
          <TextInput
            style={styles.input}
            value={email}
            onChangeText={setEmail}
            placeholder="tu@correo.com"
            placeholderTextColor="#8A8A8A"
            keyboardType="email-address"
            autoCapitalize="none"
            autoCorrect={false}
          />
          <Text style={styles.etiqueta}>Contraseña</Text>
          <TextInput
            style={styles.input}
            value={password}
            onChangeText={setPassword}
            placeholder="Contraseña"
            placeholderTextColor="#8A8A8A"
            secureTextEntry
            autoCapitalize="none"
            onFocus={desplazarFormularioAlFinal}
          />
          {registrando && (
            <>
              <Text style={styles.etiqueta}>Tipo de documento</Text>
              <View style={styles.tiposDocumento}>
                {(['CC', 'CE', 'PA', 'NIT'] as const).map((tipo) => (
                  <Pressable
                    key={tipo}
                    style={[styles.tipoDocumento, tipoDocumento === tipo && styles.tipoDocumentoActivo]}
                    onPress={() => setTipoDocumento(tipo)}
                  >
                    <Text style={[styles.tipoDocumentoTexto, tipoDocumento === tipo && styles.tipoDocumentoTextoActivo]}>{tipo}</Text>
                  </Pressable>
                ))}
              </View>
              <Text style={styles.etiqueta}>Número de documento</Text>
              <TextInput
                style={styles.input}
                value={numeroDocumento}
                onChangeText={setNumeroDocumento}
                placeholder="Número del documento"
                placeholderTextColor="#8A8A8A"
                autoCapitalize="characters"
              />
              <Pressable style={styles.botonSecundario} onPress={seleccionarDocumento}>
                <Text style={styles.textoBotonSecundario}>
                  {documento ? `Documento: ${documento.fileName || 'imagen seleccionada'}` : 'Seleccionar foto del documento'}
                </Text>
              </Pressable>
              <Text style={styles.nota}>La imagen se envía al backend PHP para validación OCR y se conserva vinculada a la solicitud KYC de la cuenta.</Text>
            </>
          )}
          <Pressable style={styles.botonPrimario} onPress={registrando ? enviarRegistro : enviarLogin} disabled={cargando}>
            {cargando
              ? <ActivityIndicator color="#111712" />
              : <Text style={styles.textoBotonPrimario}>{registrando ? 'Crear cuenta' : 'Ingresar'}</Text>}
          </Pressable>
          <Pressable onPress={() => { setError(''); setRegistrando((actual) => !actual); }}>
            <Text style={styles.enlace}>{registrando ? 'Ya tengo una cuenta' : 'Crear una cuenta de cliente'}</Text>
          </Pressable>
        </View>
      )}

      {pedidosOffline.length > 0 && (
        <>
          <Text style={styles.encabezadoSeccion}>Pedidos guardados en este dispositivo</Text>
          <Text style={styles.nota}>Estos pedidos locales no se envían ni se mezclan con el historial del servidor.</Text>
          {pedidosOffline.map((pedido) => (
            <View key={pedido.codigoPedido} style={styles.tarjetaPedido}>
              <Text style={styles.pedidoTitulo}>{pedido.codigoPedido}</Text>
              <Text style={styles.detalle}>Compra local sin sincronizar</Text>
              <Text style={styles.detalle}>Total: {formatearPrecio(pedido.total)}</Text>
              <Text style={styles.detalle}>{pedido.fecha}</Text>
            </View>
          ))}
        </>
      )}
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {!!errorOffline && <Text accessibilityRole="alert" style={styles.error}>{errorOffline}</Text>}
      {!!mensaje && <Text style={styles.mensaje}>{mensaje}</Text>}
      <Text style={styles.nota}>La cuenta y los pedidos se validan con el backend PHP. Los datos no se envían si el servidor no está disponible.</Text>
    </ScrollView>
  );
}

function formatearPrecio(valor: string | number | undefined): string {
  const numero = Number(valor) || 0;
  return `$ ${Math.round(numero).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: '#FAF5EF' },
  contenido: { padding: 22, paddingBottom: 40, gap: 12 },
  titulo: { color: '#1A1A1A', fontSize: 28, fontWeight: '900', marginTop: 16 },
  subtitulo: { color: '#4A4A4A', fontSize: 14, marginBottom: 8 },
  tarjeta: { backgroundColor: '#F5EDE3', borderColor: '#EBDFCE', borderWidth: 1, borderRadius: 18, padding: 18, gap: 10 },
  nombre: { color: '#1A1A1A', fontSize: 20, fontWeight: '800' },
  detalle: { color: '#4A4A4A', fontSize: 14 },
  rol: { color: '#B8893E', fontSize: 12, fontWeight: '800', textTransform: 'uppercase' },
  encabezadoSeccion: { color: '#1A1A1A', fontSize: 18, fontWeight: '800', marginTop: 6 },
  etiqueta: { color: '#B8893E', fontSize: 13, fontWeight: '700' },
  input: { color: '#1A1A1A', backgroundColor: '#FAF5EF', borderColor: '#EBDFCE', borderWidth: 1, borderRadius: 10, paddingHorizontal: 13, paddingVertical: 12 },
  botonPrimario: { backgroundColor: '#B8893E', borderRadius: 10, padding: 13, alignItems: 'center', marginTop: 6 },
  textoBotonPrimario: { color: '#1A1A1A', fontWeight: '900' },
  botonSecundario: { borderColor: '#D4A85A', borderWidth: 1, borderRadius: 10, padding: 11, alignItems: 'center', marginTop: 6 },
  textoBotonSecundario: { color: '#1A1A1A', fontWeight: '700' },
  tarjetaPedido: { backgroundColor: '#F5EDE3', borderColor: '#EBDFCE', borderWidth: 1, borderRadius: 14, padding: 15, gap: 5 },
  accionesPedido: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 8 },
  botonAccionPedido: { borderWidth: 1, borderColor: '#B8893E', borderRadius: 9, paddingVertical: 9, paddingHorizontal: 11 },
  textoAccionPedido: { color: '#B8893E', fontSize: 12, fontWeight: '800' },
  botonDeshabilitado: { opacity: 0.6 },
  panelRastreo: { marginTop: 8, padding: 12, gap: 8, backgroundColor: '#FAF5EF', borderRadius: 10 },
  eventoRastreo: { borderLeftWidth: 2, borderLeftColor: '#B8893E', paddingLeft: 10, paddingVertical: 4, gap: 3 },
  estadoRastreo: { color: '#B8893E', fontSize: 12, fontWeight: '900' },
  fechaRastreo: { color: '#8A8A8A', fontSize: 11 },
  pedidoTitulo: { color: '#B8893E', fontWeight: '800', fontSize: 15 },
  vacio: { color: '#4A4A4A', paddingVertical: 12 },
  tiposDocumento: { flexDirection: 'row', gap: 8 },
  tipoDocumento: { flex: 1, borderColor: '#EBDFCE', borderWidth: 1, borderRadius: 8, paddingVertical: 9, alignItems: 'center' },
  tipoDocumentoActivo: { borderColor: '#B8893E', backgroundColor: '#EBDFCE' },
  tipoDocumentoTexto: { color: '#4A4A4A', fontWeight: '700' },
  tipoDocumentoTextoActivo: { color: '#B8893E' },
  enlace: { color: '#B8893E', textAlign: 'center', fontWeight: '700', paddingVertical: 7 },
  error: { color: '#B42318', lineHeight: 20 },
  mensaje: { color: '#27804A', lineHeight: 20 },
  nota: { color: '#8A8A8A', fontSize: 12, lineHeight: 18, marginTop: 10 },
});

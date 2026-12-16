import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, BackHandler, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import {
  actualizarEstadoOrdenAdminBackend,
  cambiarArchivoProductoAdminBackend,
  guardarProductoAdminBackend,
  listarOrdenesAdminBackend,
  listarProductosAdminBackend,
  obtenerRastreoOrdenBackend,
  obtenerResumenAdminBackend,
} from './servicioBackend';
import type { EventoRastreoBackend, OrdenOperativaBackend, ProductoAdminBackend, ResumenAdminBackend } from './servicioBackend';

type Props = { alVolver: () => void };
type Seccion = 'resumen' | 'pedidos' | 'productos';
type FormularioProducto = {
  id?: number;
  sku: string;
  nombre: string;
  material: string;
  precio: string;
  stock: string;
  categoria: string;
  descripcion: string;
};

function leerChecklist(valor: unknown): Record<string, unknown> {
  let contenido = valor;
  if (typeof contenido === 'string') {
    try {
      contenido = JSON.parse(contenido);
    } catch {
      return {};
    }
  }
  return contenido && typeof contenido === 'object' && !Array.isArray(contenido)
    ? contenido as Record<string, unknown>
    : {};
}

const formularioVacio: FormularioProducto = {
  sku: '', nombre: '', material: '', precio: '', stock: '0', categoria: 'General', descripcion: '',
};

export default function PanelAdministrador({ alVolver }: Props) {
  const [seccion, setSeccion] = useState<Seccion>('resumen');
  const [resumen, setResumen] = useState<ResumenAdminBackend | null>(null);
  const [ordenes, setOrdenes] = useState<OrdenOperativaBackend[]>([]);
  const [detalleOrdenId, setDetalleOrdenId] = useState<number | null>(null);
  const [rastreoOrdenId, setRastreoOrdenId] = useState<number | null>(null);
  const [eventosRastreo, setEventosRastreo] = useState<EventoRastreoBackend[]>([]);
  const [cargandoRastreo, setCargandoRastreo] = useState(false);
  const [productos, setProductos] = useState<ProductoAdminBackend[]>([]);
  const [formulario, setFormulario] = useState<FormularioProducto>(formularioVacio);
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [notaEstado, setNotaEstado] = useState('');
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');

  const cargar = useCallback(async () => {
    setCargando(true);
    setError('');
    try {
      const [datosResumen, datosOrdenes, datosProductos] = await Promise.all([
        obtenerResumenAdminBackend(),
        listarOrdenesAdminBackend(),
        listarProductosAdminBackend(),
      ]);
      setResumen(datosResumen);
      setOrdenes(datosOrdenes);
      setProductos(datosProductos);
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo cargar el panel administrativo.');
    } finally {
      setCargando(false);
    }
  }, []);

  useEffect(() => { void cargar(); }, [cargar]);

  useEffect(() => {
    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      if (formulario.id) {
        setFormulario(formularioVacio);
        return true;
      }
      if (seccion !== 'resumen') {
        setSeccion('resumen');
        return true;
      }
      alVolver();
      return true;
    });
    return () => subscription.remove();
  }, [alVolver, formulario.id, seccion]);

  async function cambiarEstado(orden: OrdenOperativaBackend) {
    const estadoSiguiente = orden.estado === 'pendiente' || orden.estado === 'pendiente_cod'
      ? 'confirmado'
      : orden.estado === 'confirmado' ? 'en_preparacion' : 'en_transito';
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await actualizarEstadoOrdenAdminBackend({
        ordenId: orden.id,
        estado: estadoSiguiente,
        descripcion: notaEstado.trim() || `Actualización administrativa a ${estadoSiguiente.replace('_', ' ')}.`,
      });
      setNotaEstado('');
      setMensaje(`Pedido ${orden.numero_orden} actualizado a ${estadoSiguiente.replace('_', ' ')}.`);
      await cargar();
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo actualizar el pedido.');
    } finally {
      setGuardando(false);
    }
  }

  async function verHistorialRastreo(ordenId: number) {
    if (rastreoOrdenId === ordenId) {
      setRastreoOrdenId(null);
      setEventosRastreo([]);
      return;
    }
    setRastreoOrdenId(ordenId);
    setEventosRastreo([]);
    setCargandoRastreo(true);
    setError('');
    try {
      setEventosRastreo(await obtenerRastreoOrdenBackend(ordenId));
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo cargar el historial del pedido.');
    } finally {
      setCargandoRastreo(false);
    }
  }

  async function guardarProducto() {
    const precio = Number(formulario.precio);
    const stock = Number(formulario.stock);
    if (!formulario.sku.trim() || !formulario.nombre.trim() || !formulario.material.trim()
      || !Number.isFinite(precio) || precio <= 0 || !Number.isInteger(stock) || stock < 0) {
      setError('Completa SKU, nombre, material, precio válido y stock entero no negativo.');
      return;
    }
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      await guardarProductoAdminBackend({
        id: formulario.id,
        sku: formulario.sku.trim(),
        nombre: formulario.nombre.trim(),
        material: formulario.material.trim(),
        precio,
        stock,
        categoria: formulario.categoria.trim() || 'General',
        descripcion: formulario.descripcion.trim(),
      });
      setFormulario(formularioVacio);
      setMensaje('Producto guardado en el catálogo del backend.');
      await cargar();
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo guardar el producto.');
    } finally {
      setGuardando(false);
    }
  }

  async function cambiarVisibilidad(producto: ProductoAdminBackend) {
    setGuardando(true);
    setError('');
    try {
      await cambiarArchivoProductoAdminBackend(producto.id, Number(producto.activo) === 0);
      setMensaje(Number(producto.activo) === 0 ? 'Producto restaurado.' : 'Producto archivado.');
      await cargar();
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo cambiar la visibilidad del producto.');
    } finally {
      setGuardando(false);
    }
  }

  function editarProducto(producto: ProductoAdminBackend) {
    setFormulario({
      id: producto.id,
      sku: producto.sku || '',
      nombre: producto.nombre || '',
      material: producto.material || '',
      precio: String(producto.precio ?? ''),
      stock: String(producto.stock ?? 0),
      categoria: producto.categoria || 'General',
      descripcion: producto.descripcion || '',
    });
    setSeccion('productos');
  }

  return (
    <ScrollView style={styles.container} contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <View style={styles.header}>
        <View>
          <Text style={styles.kicker}>LUXOR COLLECTION</Text>
          <Text style={styles.title}>Administración</Text>
        </View>
        <Pressable onPress={alVolver} style={styles.smallButton}><Text style={styles.smallButtonText}>Mi cuenta</Text></Pressable>
      </View>
      <View style={styles.tabs}>
        {(['resumen', 'pedidos', 'productos'] as const).map((value) => (
          <Pressable key={value} onPress={() => setSeccion(value)} style={[styles.tab, seccion === value && styles.tabActive]}>
            <Text style={[styles.tabText, seccion === value && styles.tabTextActive]}>
              {value === 'resumen' ? 'Resumen' : value === 'pedidos' ? 'Pedidos' : 'Productos'}
            </Text>
          </Pressable>
        ))}
      </View>
      <Pressable onPress={() => void cargar()} disabled={cargando || guardando} style={styles.refresh}>
        <Text style={styles.refreshText}>Actualizar datos del servidor</Text>
      </Pressable>
      {cargando && <ActivityIndicator color={COLORS.gold} />}
      {seccion === 'resumen' && resumen && (
        <View style={styles.grid}>
          <Kpi label="Ventas hoy" value={precio(resumen.kpis.ventas_hoy)} />
          <Kpi label="Pedidos hoy" value={String(resumen.kpis.pedidos_hoy)} />
          <Kpi label="Entregados hoy" value={String(resumen.kpis.entregados_hoy)} />
          <Kpi label="Por gestionar" value={String(resumen.kpis.pedidos_pendientes)} />
          <Kpi label="Stock crítico" value={String(resumen.kpis.stock_critico)} />
          <Kpi label="Clientes" value={String(resumen.kpis.clientes)} />
          <Kpi label="KYC pendientes" value={String(resumen.kpis.kyc_pendientes)} />
          <Kpi label="Alertas" value={String(resumen.kpis.alertas_pendientes)} />
          <Text style={styles.section}>Pedidos recientes</Text>
          {resumen.ultimas_ordenes.map((orden) => (
            <View style={styles.card} key={orden.id}>
              <Text style={styles.cardTitle}>Pedido #{orden.id} · {orden.cliente || 'Cliente'}</Text>
              <Text style={styles.body}>{orden.estado} · {precio(orden.total)}</Text>
            </View>
          ))}
        </View>
      )}
      {seccion === 'pedidos' && ordenes.map((orden) => (
        <View style={styles.card} key={orden.id}>
          <Pressable onPress={() => setDetalleOrdenId((actual) => actual === orden.id ? null : orden.id)}>
            <Text style={styles.cardTitle}>{orden.numero_orden}</Text>
            <Text style={styles.body}>{orden.cliente || 'Cliente'} · {orden.estado}</Text>
            <Text style={styles.body}>{precio(orden.total)} · {orden.metodo_pago || 'Pago pendiente'}</Text>
            <Text style={styles.detailToggle}>
              {detalleOrdenId === orden.id ? 'Ocultar información completa' : 'Ver toda la información del pedido'}
            </Text>
          </Pressable>
          {detalleOrdenId === orden.id && (
            <View style={styles.orderDetails}>
              <Text style={styles.detailHeading}>Cliente y entrega</Text>
              {!!orden.email && <Text style={styles.body}>Correo: {orden.email}</Text>}
              {!!orden.telefono && <Text style={styles.body}>Teléfono: {orden.telefono}</Text>}
              {!!orden.direccion && <Text style={styles.body}>Dirección: {orden.direccion}</Text>}
              {!!orden.ciudad && <Text style={styles.body}>Ciudad: {orden.ciudad}</Text>}
              {!!orden.departamento_envio && <Text style={styles.body}>Departamento: {orden.departamento_envio}</Text>}
              {!!orden.fecha_creacion && <Text style={styles.body}>Creado: {orden.fecha_creacion}</Text>}
              {!!orden.prioridad_envio && <Text style={styles.body}>Prioridad: {orden.prioridad_envio}</Text>}
              {!!orden.dias_entrega && <Text style={styles.body}>Plazo estimado: {orden.dias_entrega} días</Text>}
              {!!orden.fecha_entrega_estimada && <Text style={styles.body}>Entrega estimada: {orden.fecha_entrega_estimada}</Text>}
              {!!orden.guia_transporte && <Text style={styles.body}>Guía: {orden.guia_transporte}</Text>}
              <Text style={styles.body}>Repartidor: {orden.repartidor_id ? `#${orden.repartidor_id}` : 'Sin asignar'}</Text>
              {!!orden.fecha_entrega_confirmada && <Text style={styles.body}>Entregado: {orden.fecha_entrega_confirmada}</Text>}
              {!!orden.pago_recibido_en && <Text style={styles.body}>Pago contraentrega recibido: {orden.pago_recibido_en}</Text>}
              <Text style={styles.body}>Evidencia de entrega: {orden.evidencia_entrega ? 'Registrada' : 'Pendiente'}</Text>

              <Text style={styles.detailHeading}>Pago y valores</Text>
              <Text style={styles.body}>Estado de pago: {orden.estado_pago || 'No disponible'}</Text>
              {!!orden.subtotal && <Text style={styles.body}>Subtotal: {precio(orden.subtotal)}</Text>}
              {!!orden.descuento && <Text style={styles.body}>Descuento: -{precio(orden.descuento)}</Text>}
              <Text style={styles.body}>Seguro: {precio(orden.seguro_transporte || 0)}</Text>
              <Text style={styles.body}>Envío: {precio(orden.flete || 0)}</Text>
              <Text style={styles.body}>Total: {precio(orden.total)}</Text>

              <Text style={styles.detailHeading}>Productos</Text>
              {(orden.items || []).map((item, index) => (
                <Text key={`${orden.id}-item-${index}`} style={styles.body}>
                  {(item.nombre || 'Producto')}{item.producto_id ? ` (#${item.producto_id})` : ''}
                  {' · '}{item.cantidad || 0} × {precio(item.precio_unitario || 0)}
                  {' = '}{precio(item.subtotal || 0)}
                </Text>
              ))}

              {(!!orden.calidad_items || !!orden.calidad_comentarios || !!orden.calidad_fecha) && (
                <>
                  <Text style={styles.detailHeading}>Revisión de calidad</Text>
                  {Object.entries(leerChecklist(orden.calidad_items)).map(([nombre, conforme]) => (
                    <Text key={nombre} style={styles.body}>
                      {nombre}: {conforme ? 'Conforme' : 'Revisar'}
                    </Text>
                  ))}
                  {!!orden.calidad_comentarios && <Text style={styles.body}>Observaciones: {orden.calidad_comentarios}</Text>}
                  {orden.calidad_aprobado !== null && orden.calidad_aprobado !== undefined && (
                    <Text style={styles.body}>Resultado: {orden.calidad_aprobado ? 'Aprobado' : 'Con observaciones'}</Text>
                  )}
                  {!!orden.calidad_fecha && <Text style={styles.body}>Inspección: {orden.calidad_fecha}</Text>}
                </>
              )}
                  <Text style={styles.detailHeading}>Historial de seguimiento</Text>
                  <Pressable
                    style={styles.outlineButton}
                    onPress={() => void verHistorialRastreo(orden.id)}
                    disabled={cargandoRastreo}
                  >
                    <Text style={styles.outlineButtonText}>
                      {rastreoOrdenId === orden.id ? 'Ocultar historial' : 'Consultar movimientos'}
                    </Text>
                  </Pressable>
                  {rastreoOrdenId === orden.id && (
                    <View style={styles.orderDetails}>
                      {cargandoRastreo && <ActivityIndicator color={COLORS.gold} />}
                      {!cargandoRastreo && eventosRastreo.length === 0 && (
                        <Text style={styles.body}>No hay movimientos de seguimiento registrados.</Text>
                      )}
                      {eventosRastreo.map((evento) => (
                        <View key={evento.id} style={styles.trackingEvent}>
                          <Text style={styles.detailHeading}>{evento.estado.replace(/_/g, ' ').toUpperCase()}</Text>
                          <Text style={styles.body}>{evento.descripcion}</Text>
                          <Text style={styles.muted}>{new Date(evento.fecha).toLocaleString('es-CO')}</Text>
                        </View>
                      ))}
                    </View>
                  )}
            </View>
          )}
          {['pendiente', 'pendiente_cod', 'confirmado', 'en_preparacion', 'incidencia_calidad'].includes(orden.estado) && (
            <>
              {orden.estado === 'incidencia_calidad' && (
                <TextInput
                  style={styles.input}
                  value={notaEstado}
                  onChangeText={setNotaEstado}
                  placeholder="Describe la revisión para liberar el pedido"
                  placeholderTextColor={COLORS.muted}
                />
              )}
              <Pressable
                style={styles.button}
                disabled={guardando || (orden.estado === 'incidencia_calidad' && !notaEstado.trim())}
                onPress={() => void cambiarEstado(orden)}
              >
                <Text style={styles.buttonText}>
                  {orden.estado === 'pendiente' || orden.estado === 'pendiente_cod' ? 'Confirmar pedido'
                    : orden.estado === 'confirmado' ? 'Marcar en preparación'
                      : orden.estado === 'incidencia_calidad' ? 'Liberar a tránsito' : 'Enviar a tránsito'}
                </Text>
              </Pressable>
            </>
          )}
        </View>
      ))}
      {seccion === 'productos' && (
        <>
          <View style={styles.card}>
            <Text style={styles.cardTitle}>{formulario.id ? 'Editar producto' : 'Crear producto'}</Text>
            <Field label="SKU" value={formulario.sku} onChange={(sku) => setFormulario((old) => ({ ...old, sku }))} />
            <Field label="Nombre" value={formulario.nombre} onChange={(nombre) => setFormulario((old) => ({ ...old, nombre }))} />
            <Field label="Material" value={formulario.material} onChange={(material) => setFormulario((old) => ({ ...old, material }))} />
            <Field label="Precio COP" value={formulario.precio} keyboardType="numeric" onChange={(precio) => setFormulario((old) => ({ ...old, precio }))} />
            <Field label="Stock" value={formulario.stock} keyboardType="numeric" onChange={(stock) => setFormulario((old) => ({ ...old, stock }))} />
            <Field label="Categoría" value={formulario.categoria} onChange={(categoria) => setFormulario((old) => ({ ...old, categoria }))} />
            <Field label="Descripción" value={formulario.descripcion} onChange={(descripcion) => setFormulario((old) => ({ ...old, descripcion }))} />
            <Pressable style={styles.button} onPress={() => void guardarProducto()} disabled={guardando}>
              <Text style={styles.buttonText}>{formulario.id ? 'Guardar cambios' : 'Crear en catálogo'}</Text>
            </Pressable>
            {!!formulario.id && (
              <Pressable style={styles.outlineButton} onPress={() => setFormulario(formularioVacio)}>
                <Text style={styles.outlineButtonText}>Cancelar edición</Text>
              </Pressable>
            )}
          </View>
          {productos.map((producto) => (
            <View style={styles.card} key={producto.id}>
              <Text style={styles.cardTitle}>{producto.nombre}</Text>
              <Text style={styles.body}>{producto.sku} · {producto.material} · Stock: {producto.stock}</Text>
              <Text style={styles.body}>{precio(producto.precio)} · {Number(producto.activo) === 0 ? 'Archivado' : 'Activo'}</Text>
              <View style={styles.actions}>
                <Pressable onPress={() => editarProducto(producto)} style={styles.outlineButton}><Text style={styles.outlineButtonText}>Editar</Text></Pressable>
                <Pressable onPress={() => void cambiarVisibilidad(producto)} disabled={guardando} style={styles.outlineButton}>
                  <Text style={styles.outlineButtonText}>{Number(producto.activo) === 0 ? 'Restaurar' : 'Archivar'}</Text>
                </Pressable>
              </View>
            </View>
          ))}
        </>
      )}
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {!!mensaje && <Text style={styles.success}>{mensaje}</Text>}
    </ScrollView>
  );
}

function Kpi({ label, value }: { label: string; value: string }) {
  return <View style={styles.kpi}><Text style={styles.kpiLabel}>{label}</Text><Text style={styles.kpiValue}>{value}</Text></View>;
}

function Field({ label, value, onChange, keyboardType }: {
  label: string; value: string; onChange: (value: string) => void; keyboardType?: 'numeric';
}) {
  return (
    <>
      <Text style={styles.label}>{label}</Text>
      <TextInput style={styles.input} value={value} onChangeText={onChange} keyboardType={keyboardType} placeholderTextColor={COLORS.muted} />
    </>
  );
}

function precio(value: string | number): string {
  return `$ ${Math.round(Number(value) || 0).toLocaleString('es-CO')}`;
}

const COLORS = { cream: '#FAF5EF', card: '#F5EDE3', gold: '#B8893E', ink: '#1A1A1A', soft: '#4A4A4A', muted: '#8A8A8A', line: '#EBDFCE' };
const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: COLORS.cream },
  content: { padding: 18, paddingBottom: 44, gap: 12 },
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 16 },
  kicker: { color: COLORS.gold, fontSize: 10, fontWeight: '800', letterSpacing: 2 },
  title: { color: COLORS.ink, fontSize: 27, fontWeight: '800' },
  section: { width: '100%', color: COLORS.ink, fontSize: 18, fontWeight: '800', marginTop: 12 },
  tabs: { flexDirection: 'row', gap: 8 },
  tab: { flex: 1, borderWidth: 1, borderColor: COLORS.line, borderRadius: 10, paddingVertical: 11, alignItems: 'center', backgroundColor: '#FFF' },
  tabActive: { backgroundColor: COLORS.gold, borderColor: COLORS.gold },
  tabText: { color: COLORS.soft, fontWeight: '700' },
  tabTextActive: { color: COLORS.ink },
  refresh: { padding: 10, alignItems: 'center' },
  refreshText: { color: COLORS.gold, fontWeight: '700' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  kpi: { backgroundColor: COLORS.card, borderRadius: 12, padding: 14, minWidth: '47%', flexGrow: 1 },
  kpiLabel: { color: COLORS.soft, fontSize: 12 },
  kpiValue: { color: COLORS.ink, fontSize: 19, fontWeight: '800', marginTop: 5 },
  card: { backgroundColor: '#FFF', borderWidth: 1, borderColor: COLORS.line, borderRadius: 14, padding: 15, gap: 8 },
  cardTitle: { color: COLORS.ink, fontWeight: '800', fontSize: 15 },
  body: { color: COLORS.soft, fontSize: 13, lineHeight: 19 },
  detailToggle: { color: COLORS.gold, fontSize: 12, fontWeight: '800', marginTop: 4 },
  orderDetails: { borderTopWidth: 1, borderTopColor: COLORS.line, paddingTop: 10, gap: 3 },
  detailHeading: { color: COLORS.ink, fontSize: 13, fontWeight: '800', marginTop: 8 },
  trackingEvent: { borderLeftWidth: 2, borderLeftColor: COLORS.gold, paddingLeft: 10, paddingVertical: 4, gap: 2 },
  muted: { color: COLORS.muted, fontSize: 11 },
  button: { backgroundColor: COLORS.gold, borderRadius: 10, padding: 13, alignItems: 'center', marginTop: 4 },
  buttonText: { color: COLORS.ink, fontWeight: '800' },
  smallButton: { backgroundColor: COLORS.card, paddingVertical: 9, paddingHorizontal: 12, borderRadius: 9 },
  smallButtonText: { color: COLORS.gold, fontWeight: '700' },
  outlineButton: { borderWidth: 1, borderColor: COLORS.gold, borderRadius: 9, paddingVertical: 9, paddingHorizontal: 12, alignItems: 'center' },
  outlineButtonText: { color: COLORS.gold, fontWeight: '700' },
  actions: { flexDirection: 'row', gap: 8, marginTop: 4 },
  label: { color: COLORS.soft, fontWeight: '700', fontSize: 12, marginTop: 2 },
  input: { color: COLORS.ink, backgroundColor: COLORS.cream, borderWidth: 1, borderColor: COLORS.line, borderRadius: 9, paddingHorizontal: 12, paddingVertical: 11 },
  error: { color: '#B42318', lineHeight: 20 },
  success: { color: '#27804A', lineHeight: 20 },
});

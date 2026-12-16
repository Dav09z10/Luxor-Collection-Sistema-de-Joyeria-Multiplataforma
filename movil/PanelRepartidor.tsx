import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, BackHandler, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import type { ImagePickerAsset } from 'expo-image-picker';
import {
  listarPedidosRepartidorBackend,
  registrarEntregaRepartidorBackend,
} from './servicioBackend';
import type { OrdenOperativaBackend } from './servicioBackend';

type Props = { alVolver: () => void };
type PuntoCalidad = 'broches' | 'limpieza' | 'engaste' | 'sellado';
type Checklist = Record<PuntoCalidad, boolean | null>;
const PUNTOS: PuntoCalidad[] = ['broches', 'limpieza', 'engaste', 'sellado'];
const checklistVacio = (): Checklist => ({ broches: null, limpieza: null, engaste: null, sellado: null });
const COLORS = { cream: '#FAF5EF', card: '#F5EDE3', gold: '#B8893E', ink: '#1A1A1A', soft: '#4A4A4A', muted: '#8A8A8A', line: '#EBDFCE' };

export default function PanelRepartidor({ alVolver }: Props) {
  const [pedidos, setPedidos] = useState<OrdenOperativaBackend[]>([]);
  const [ordenActiva, setOrdenActiva] = useState<number | null>(null);
  const [checklist, setChecklist] = useState<Checklist>(checklistVacio);
  const [comentarios, setComentarios] = useState('');
  const [pagoRecibido, setPagoRecibido] = useState(false);
  const [evidencia, setEvidencia] = useState<ImagePickerAsset | null>(null);
  const [cargando, setCargando] = useState(true);
  const [guardando, setGuardando] = useState(false);
  const [error, setError] = useState('');
  const [mensaje, setMensaje] = useState('');

  const cargar = useCallback(async () => {
    setCargando(true);
    setError('');
    try {
      setPedidos(await listarPedidosRepartidorBackend());
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudieron cargar las entregas asignadas.');
    } finally {
      setCargando(false);
    }
  }, []);

  useEffect(() => { void cargar(); }, [cargar]);

  useEffect(() => {
    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      if (ordenActiva !== null) {
        setOrdenActiva(null);
        setEvidencia(null);
        setChecklist(checklistVacio());
        return true;
      }
      alVolver();
      return true;
    });
    return () => subscription.remove();
  }, [alVolver, ordenActiva]);

  function abrirRevision(ordenId: number) {
    setOrdenActiva(ordenId);
    setChecklist(checklistVacio());
    setComentarios('');
    setPagoRecibido(false);
    setEvidencia(null);
    setError('');
    setMensaje('');
  }

  async function elegirEvidencia() {
    setError('');
    try {
      const permiso = await ImagePicker.requestMediaLibraryPermissionsAsync();
      if (!permiso.granted) {
        setError('Permite el acceso a fotos para adjuntar la evidencia de entrega.');
        return;
      }
      const resultado = await ImagePicker.launchImageLibraryAsync({
        mediaTypes: ImagePicker.MediaTypeOptions.Images,
        quality: 0.8,
      });
      if (resultado.canceled) return;
      const foto = resultado.assets[0];
      if (foto.fileSize && foto.fileSize > 5 * 1024 * 1024) {
        setError('La foto no puede superar 5 MB.');
        return;
      }
      if (foto.mimeType && !['image/jpeg', 'image/png', 'image/webp'].includes(foto.mimeType)) {
        setError('La evidencia debe ser JPG, PNG o WebP.');
        return;
      }
      setEvidencia(foto);
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo seleccionar la evidencia.');
    }
  }

  async function confirmarEntrega(orden: OrdenOperativaBackend) {
    if (PUNTOS.some((punto) => checklist[punto] === null)) {
      setError('Responde Sí o No en cada punto de calidad.');
      return;
    }
    if (PUNTOS.some((punto) => checklist[punto] === false) && !comentarios.trim()) {
      setError('Describe los problemas observados para que administración pueda revisarlos.');
      return;
    }
    if (!evidencia) {
      setError('Adjunta una foto JPG, PNG o WebP como evidencia.');
      return;
    }
    setGuardando(true);
    setError('');
    setMensaje('');
    try {
      const archivo = evidencia.file ?? await fetch(evidencia.uri).then((response) => {
        if (!response.ok) throw new Error('No se pudo leer la foto seleccionada.');
        return response.blob();
      });
      if (!archivo) throw new Error('No se pudo obtener el archivo de la foto seleccionada.');
      const respuestas = {
        broches: checklist.broches === true,
        limpieza: checklist.limpieza === true,
        engaste: checklist.engaste === true,
        sellado: checklist.sellado === true,
      };
      await registrarEntregaRepartidorBackend({
        ordenId: orden.id,
        evidencia: archivo,
        nombreArchivo: evidencia.fileName || `evidencia-${orden.numero_orden}.jpg`,
        checklist: respuestas,
        comentarios: comentarios.trim(),
        pagoRecibido,
      });
      setMensaje(`La revisión de ${orden.numero_orden} fue registrada en el backend.`);
      setOrdenActiva(null);
      await cargar();
    } catch (fallo) {
      setError(fallo instanceof Error ? fallo.message : 'No se pudo registrar la entrega.');
    } finally {
      setGuardando(false);
    }
  }

  return (
    <ScrollView style={styles.container} contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <View style={styles.header}>
        <View><Text style={styles.kicker}>LUXOR COLLECTION</Text><Text style={styles.title}>Mis entregas</Text></View>
        <Pressable onPress={alVolver} style={styles.smallButton}><Text style={styles.smallButtonText}>Mi cuenta</Text></Pressable>
      </View>
      <Pressable onPress={() => void cargar()} disabled={cargando || guardando} style={styles.refresh}>
        <Text style={styles.refreshText}>Actualizar asignaciones</Text>
      </Pressable>
      {cargando && <ActivityIndicator color={COLORS.gold} />}
      {!cargando && pedidos.length === 0 && <Text style={styles.body}>No hay pedidos asignados a esta cuenta.</Text>}
      {pedidos.map((orden) => (
        <View key={orden.id} style={styles.card}>
          <Text style={styles.cardTitle}>{orden.numero_orden}</Text>
          <Text style={styles.body}>Estado: {orden.estado} · Pago: {orden.estado_pago}</Text>
          <Text style={styles.body}>{orden.cliente || 'Cliente'} · {orden.telefono || 'Sin teléfono'}</Text>
          <Text style={styles.body}>{orden.direccion || ''}, {orden.ciudad || ''} {orden.departamento_envio || ''}</Text>
          {!!orden.fecha_entrega_estimada && <Text style={styles.body}>Entrega estimada: {orden.fecha_entrega_estimada}</Text>}
          <Text style={styles.cardTitle}>{precio(orden.total)}</Text>
          {orden.estado === 'en_transito' && (
            <Pressable style={styles.button} onPress={() => abrirRevision(orden.id)}>
              <Text style={styles.buttonText}>{ordenActiva === orden.id ? 'Revisión abierta' : 'Revisar y registrar entrega'}</Text>
            </Pressable>
          )}
          {ordenActiva === orden.id && (
            <View style={styles.form}>
              <Text style={styles.section}>Inspección de calidad</Text>
              {PUNTOS.map((punto) => (
                <View key={punto} style={styles.row}>
                  <Text style={styles.body}>{etiqueta(punto)}</Text>
                  <View style={styles.choices}>
                    {([true, false] as const).map((valor) => (
                      <Pressable
                        key={String(valor)}
                        onPress={() => setChecklist((actual) => ({ ...actual, [punto]: valor }))}
                        style={[styles.choice, checklist[punto] === valor && styles.choiceActive]}
                      >
                        <Text style={[styles.choiceText, checklist[punto] === valor && styles.choiceTextActive]}>{valor ? 'Sí' : 'No'}</Text>
                      </Pressable>
                    ))}
                  </View>
                </View>
              ))}
              <TextInput
                style={[styles.input, styles.multiline]}
                value={comentarios}
                onChangeText={setComentarios}
                placeholder="Observaciones; obligatorio si algún punto está en No"
                placeholderTextColor={COLORS.muted}
                multiline
              />
              <Pressable style={styles.outlineButton} onPress={() => void elegirEvidencia()}>
                <Text style={styles.outlineButtonText}>{evidencia?.fileName || 'Adjuntar foto de evidencia'}</Text>
              </Pressable>
              {orden.metodo_pago?.toLowerCase() === 'cod' && (
                <Pressable style={styles.row} onPress={() => setPagoRecibido((actual) => !actual)}>
                  <Text style={styles.body}>Recibí el pago contraentrega</Text>
                  <Text style={styles.checkbox}>{pagoRecibido ? '✓' : '○'}</Text>
                </Pressable>
              )}
              <Pressable style={styles.button} onPress={() => void confirmarEntrega(orden)} disabled={guardando}>
                <Text style={styles.buttonText}>{guardando ? 'Registrando…' : 'Enviar revisión y entrega'}</Text>
              </Pressable>
            </View>
          )}
        </View>
      ))}
      {!!error && <Text accessibilityRole="alert" style={styles.error}>{error}</Text>}
      {!!mensaje && <Text style={styles.success}>{mensaje}</Text>}
    </ScrollView>
  );
}

function etiqueta(punto: PuntoCalidad): string {
  return punto === 'broches' ? 'Broches seguros' : punto === 'limpieza' ? 'Limpieza' : punto === 'engaste' ? 'Engaste firme' : 'Sellado correcto';
}

function precio(value: string | number): string {
  return `$ ${Math.round(Number(value) || 0).toLocaleString('es-CO')}`;
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: COLORS.cream },
  content: { padding: 18, paddingBottom: 44, gap: 12 },
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 16 },
  kicker: { color: COLORS.gold, fontSize: 10, fontWeight: '800', letterSpacing: 2 },
  title: { color: COLORS.ink, fontSize: 27, fontWeight: '800' },
  refresh: { padding: 10, alignItems: 'center' },
  refreshText: { color: COLORS.gold, fontWeight: '700' },
  card: { backgroundColor: '#FFF', borderWidth: 1, borderColor: COLORS.line, borderRadius: 14, padding: 15, gap: 8 },
  cardTitle: { color: COLORS.ink, fontWeight: '800', fontSize: 15 },
  body: { color: COLORS.soft, fontSize: 13, lineHeight: 19, flexShrink: 1 },
  button: { backgroundColor: COLORS.gold, borderRadius: 10, padding: 13, alignItems: 'center', marginTop: 4 },
  buttonText: { color: COLORS.ink, fontWeight: '800' },
  smallButton: { backgroundColor: COLORS.card, paddingVertical: 9, paddingHorizontal: 12, borderRadius: 9 },
  smallButtonText: { color: COLORS.gold, fontWeight: '700' },
  form: { gap: 10, marginTop: 8 },
  section: { color: COLORS.ink, fontSize: 16, fontWeight: '800' },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10 },
  choices: { flexDirection: 'row', gap: 7 },
  choice: { borderWidth: 1, borderColor: COLORS.line, borderRadius: 8, paddingVertical: 7, paddingHorizontal: 12 },
  choiceActive: { borderColor: COLORS.gold, backgroundColor: COLORS.card },
  choiceText: { color: COLORS.soft, fontWeight: '700' },
  choiceTextActive: { color: COLORS.gold },
  input: { color: COLORS.ink, backgroundColor: COLORS.cream, borderWidth: 1, borderColor: COLORS.line, borderRadius: 9, paddingHorizontal: 12, paddingVertical: 11 },
  multiline: { minHeight: 82, textAlignVertical: 'top' },
  outlineButton: { borderWidth: 1, borderColor: COLORS.gold, borderRadius: 9, padding: 11, alignItems: 'center' },
  outlineButtonText: { color: COLORS.gold, fontWeight: '700' },
  checkbox: { color: COLORS.gold, fontSize: 20, fontWeight: '900' },
  error: { color: '#B42318', lineHeight: 20 },
  success: { color: '#27804A', lineHeight: 20 },
});

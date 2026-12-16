import { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  Text,
  TextInput,
  View,
} from 'react-native';
import { consultarConserje } from './servicioBackend';

type SugerenciaProducto = { id: string; nombre: string; material?: string; precio?: number | string };
type Mensaje = {
  id: string;
  autor: 'cliente' | 'conserje';
  texto: string;
  productos?: SugerenciaProducto[];
};

export default function ConserjePHP({
  enLinea,
  onCerrar,
  onAbrirProducto,
}: {
  enLinea: boolean;
  onCerrar: () => void;
  onAbrirProducto: (id: string) => void;
}) {
  const [mensajes, setMensajes] = useState<Mensaje[]>([{
    id: 'saludo',
    autor: 'conserje',
    texto: 'Hola, soy el conserje de Luxor Collection. ¿En qué puedo ayudarte?',
  }]);
  const [texto, setTexto] = useState('');
  const [solicitud, setSolicitud] = useState<unknown>(null);
  const [consultando, setConsultando] = useState(false);
  const [error, setError] = useState('');
  const lista = useRef<FlatList<Mensaje>>(null);

  useEffect(() => {
    lista.current?.scrollToEnd({ animated: true });
  }, [mensajes]);

  async function enviar(): Promise<void> {
    const pregunta = texto.trim();
    if (!pregunta || consultando) return;
    setTexto('');
    setError('');
    setMensajes((actuales) => [...actuales, { id: `${Date.now()}-u`, autor: 'cliente', texto: pregunta }]);
    if (!enLinea) {
      setError('El backend no está disponible. Este conserje necesita conexión; el asistente local sigue disponible.');
      return;
    }

    setConsultando(true);
    try {
      const resultado = await consultarConserje(pregunta, solicitud);
      setSolicitud(resultado.solicitud || null);
      setMensajes((actuales) => [...actuales, {
        id: `${Date.now()}-a`,
        autor: 'conserje' as const,
        texto: resultado.respuesta,
        productos: resultado.productos?.map((producto) => ({
          id: String(producto.id),
          nombre: producto.nombre || 'Producto',
          material: producto.material || undefined,
          precio: producto.precio || undefined,
        })),
      }].slice(-40));
    } catch (consultaError) {
      setError(consultaError instanceof Error ? consultaError.message : 'No se pudo consultar el conserje.');
    } finally {
      setConsultando(false);
    }
  }

  return (
    <KeyboardAvoidingView
      style={{ flex: 1, minHeight: 0, backgroundColor: '#FAF5EF', padding: 18 }}
      behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
    >
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 }}>
        <View>
          <Text style={{ color: '#B8893E', fontSize: 20, fontWeight: '800' }}>Conserje Luxor</Text>
          <Text style={{ color: enLinea ? '#8FE0BC' : '#EE9AA8', fontSize: 12, marginTop: 4 }}>
            {enLinea ? 'Conectado al backend PHP' : 'Backend desconectado'}
          </Text>
        </View>
        <Pressable onPress={onCerrar} accessibilityRole="button" accessibilityLabel="Cerrar conserje">
          <Text style={{ color: '#B8893E', fontSize: 16, padding: 8 }}>Cerrar</Text>
        </Pressable>
      </View>

      <FlatList
        ref={lista}
        style={{ flex: 1, minHeight: 0 }}
        data={mensajes}
        keyExtractor={(item) => item.id}
        keyboardShouldPersistTaps="handled"
        keyboardDismissMode={Platform.OS === 'ios' ? 'interactive' : 'on-drag'}
        automaticallyAdjustKeyboardInsets={Platform.OS === 'ios'}
        contentContainerStyle={{ gap: 10, paddingVertical: 8 }}
        renderItem={({ item }) => (
          <View style={{
            alignSelf: item.autor === 'cliente' ? 'flex-end' : 'flex-start',
            maxWidth: '88%',
            backgroundColor: item.autor === 'cliente' ? '#B8893E' : '#F5EDE3',
            borderColor: '#EBDFCE',
            borderWidth: 1,
            borderRadius: 12,
            padding: 12,
          }}>
            <Text style={{ color: '#1A1A1A', fontSize: 14, lineHeight: 20 }}>{item.texto}</Text>
            {item.productos?.map((producto) => (
              <Pressable
                key={producto.id}
                onPress={() => onAbrirProducto(producto.id)}
                style={{ marginTop: 8, padding: 10, borderRadius: 8, backgroundColor: '#FAF5EF' }}
              >
                <Text style={{ color: '#1A1A1A', fontWeight: '700' }}>{producto.nombre}</Text>
                {!!producto.material && <Text style={{ color: '#4A4A4A', fontSize: 12 }}>{producto.material}</Text>}
                {!!producto.precio && <Text style={{ color: '#B8893E', fontSize: 12 }}>{producto.precio}</Text>}
              </Pressable>
            ))}
          </View>
        )}
      />

      {!!error && <Text accessibilityRole="alert" style={{ color: '#B42318', marginBottom: 8 }}>{error}</Text>}
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <TextInput
          value={texto}
          onChangeText={setTexto}
          onSubmitEditing={enviar}
          placeholder="Escribe tu consulta..."
          placeholderTextColor="#8A8A8A"
          returnKeyType="send"
          editable={!consultando}
          onFocus={() => requestAnimationFrame(() => lista.current?.scrollToEnd({ animated: true }))}
          maxLength={1000}
          style={{
            flex: 1,
            borderColor: '#EBDFCE',
            borderWidth: 1,
            borderRadius: 8,
            color: '#1A1A1A',
            paddingHorizontal: 12,
            paddingVertical: 10,
          }}
        />
        <Pressable
          onPress={enviar}
          disabled={consultando || !texto.trim()}
          style={{ minWidth: 64, alignItems: 'center', backgroundColor: '#B8893E', borderRadius: 8, padding: 12 }}
          accessibilityRole="button"
          accessibilityLabel="Enviar consulta al conserje"
        >
          {consultando
            ? <ActivityIndicator color="#07130F" />
            : <Text style={{ color: '#1A1A1A', fontWeight: '800' }}>Enviar</Text>}
        </Pressable>
      </View>
    </KeyboardAvoidingView>
  );
}

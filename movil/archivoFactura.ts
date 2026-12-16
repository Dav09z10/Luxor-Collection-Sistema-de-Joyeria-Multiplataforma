import * as FileSystem from 'expo-file-system/legacy';
import * as Sharing from 'expo-sharing';
import { Platform } from 'react-native';
import { descargarFacturaPdfBackend } from './servicioBackend';

function blobABase64(blob: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => {
      if (typeof reader.result !== 'string') {
        reject(new Error('No fue posible preparar el archivo PDF.'));
        return;
      }
      const base64 = reader.result.split(',')[1];
      if (!base64) {
        reject(new Error('La factura descargada está vacía.'));
        return;
      }
      resolve(base64);
    };
    reader.onerror = () => reject(new Error('No fue posible leer la factura PDF descargada.'));
    reader.readAsDataURL(blob);
  });
}

export async function guardarFacturaPdf(ordenId: number, numeroOrden: string): Promise<void> {
  const blob = await descargarFacturaPdfBackend(ordenId);
  const nombreArchivo = `luxor-factura-${numeroOrden.replace(/[^A-Za-z0-9_-]/g, '-')}.pdf`;

  if (Platform.OS === 'web') {
    const url = URL.createObjectURL(blob);
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.download = nombreArchivo;
    enlace.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    return;
  }

  if (!FileSystem.cacheDirectory) throw new Error('El dispositivo no tiene una carpeta temporal disponible.');
  const ruta = `${FileSystem.cacheDirectory}${nombreArchivo}`;
  await FileSystem.writeAsStringAsync(ruta, await blobABase64(blob), {
    encoding: FileSystem.EncodingType.Base64,
  });
  if (!(await Sharing.isAvailableAsync())) {
    throw new Error('No hay una aplicación disponible para guardar o compartir el PDF.');
  }
  await Sharing.shareAsync(ruta, {
    dialogTitle: 'Guardar factura PDF',
    mimeType: 'application/pdf',
    UTI: 'com.adobe.pdf',
  });
}

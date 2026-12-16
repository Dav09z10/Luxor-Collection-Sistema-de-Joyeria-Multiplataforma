/*
 * Punto único de entrada de la aplicación para web y móvil.
 * Expo carga este módulo primero y espera que se registre un componente raíz;
 * la navegación y la lógica de negocio permanecen dentro de App.
 */
import { registerRootComponent } from 'expo';
import React from 'react';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';

/*
 * App concentra el estado global del catálogo y decide qué vista se muestra.
 * Los componentes de cámara, compra y asistente se conectan desde App mediante
 * props y callbacks, por lo que este archivo no contiene su lógica interna.
 */
import App from './App';

function Root() {
  return React.createElement(
    SafeAreaProvider,
    null,
    React.createElement(
      SafeAreaView,
      { edges: ['bottom'], style: { flex: 1, backgroundColor: '#FAF5EF' } },
      React.createElement(App),
    ),
  );
}

/*
 * Registra App con el runtime correcto de Expo. La misma llamada sirve cuando
 * se inicia el proyecto en Expo Go y cuando se genera una compilación nativa;
 * por eso no se registra AppRegistry manualmente para cada plataforma.
 */
registerRootComponent(Root);

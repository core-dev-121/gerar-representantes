// GPS: a localização é lida SOMENTE enquanto a tela de check-in/check-out está aberta (LGPD).

export function distancia(lat1, lng1, lat2, lng2) {
  const R = 6371000;
  const rad = (g) => (g * Math.PI) / 180;
  const dLat = rad(lat2 - lat1);
  const dLng = rad(lng2 - lng1);
  const a = Math.sin(dLat / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLng / 2) ** 2;
  return 2 * R * Math.asin(Math.min(1, Math.sqrt(a)));
}

const ehIOS = () => /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

export function textoErroGps(err) {
  if (!('geolocation' in navigator)) return 'Este aparelho ou navegador não oferece GPS.';
  if (!window.isSecureContext) return 'O GPS só funciona em conexão segura (https).';
  switch (err?.code) {
    case 1:
      return ehIOS()
        ? 'Permissão de localização negada. No iPhone: Ajustes › Privacidade e Segurança › Serviços de Localização › Safari (ou o app) › "Durante o Uso" e "Localização Precisa".'
        : 'Permissão de localização negada. Toque no cadeado ao lado do endereço (ou em Configurações do site) e permita "Localização" para este app.';
    case 2: return 'Não foi possível obter a localização. Verifique se o GPS do celular está ligado.';
    case 3: return 'O GPS demorou para responder. Vá para perto de uma janela ou ao ar livre e tente de novo.';
    default: return 'Não foi possível obter a localização.';
  }
}

/**
 * Acompanha o GPS enquanto a tela estiver aberta. Chama aoAtualizar({lat,lng,precisao,em}) a cada leitura
 * (mantendo sempre a mais precisa dos últimos 30 s) e aoErro(err). Retorna função para parar.
 */
export function acompanharPosicao({ aoAtualizar, aoErro }) {
  if (!('geolocation' in navigator)) {
    aoErro?.({ code: 0 });
    return () => {};
  }
  let melhor = null;
  const id = navigator.geolocation.watchPosition(
    (p) => {
      const leitura = {
        lat: p.coords.latitude,
        lng: p.coords.longitude,
        precisao: Math.round(p.coords.accuracy),
        em: new Date(p.timestamp || Date.now()).toISOString(),
        t: Date.now(),
      };
      if (!melhor || leitura.precisao <= melhor.precisao || Date.now() - melhor.t > 30000) melhor = leitura;
      aoAtualizar?.(melhor);
    },
    (e) => aoErro?.(e),
    { enableHighAccuracy: true, maximumAge: 0, timeout: 30000 }
  );
  return () => navigator.geolocation.clearWatch(id);
}

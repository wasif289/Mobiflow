import { ImageResponse } from 'next/og';

export const alt = 'MobiFlow: mobile shop software';
export const size = { width: 1200, height: 630 };
export const contentType = 'image/png';

/** The picture WhatsApp, Facebook and LinkedIn show when someone shares the website link. */
export default function OgImage() {
  return new ImageResponse(
    (
      <div style={{ width: '100%', height: '100%', display: 'flex', flexDirection: 'column', justifyContent: 'center', padding: 80, background: 'linear-gradient(135deg,#060a14 0%,#0f2a6b 100%)', color: 'white', fontFamily: 'sans-serif' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 20 }}>
          <div style={{ width: 84, height: 84, borderRadius: 20, background: 'linear-gradient(135deg,#3b82f6,#4338ca)', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 38, fontWeight: 900 }}>MF</div>
          <div style={{ fontSize: 44, fontWeight: 700 }}>MobiFlow</div>
        </div>
        <div style={{ marginTop: 50, fontSize: 64, fontWeight: 800, lineHeight: 1.1, maxWidth: 980 }}>Run your mobile shop by IMEI, not by guesswork</div>
        <div style={{ marginTop: 28, fontSize: 30, color: '#a5b4fc' }}>Stock · Sales & receipts · Branches · Khata · Profit</div>
      </div>
    ),
    size,
  );
}

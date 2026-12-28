type Reader = (canvas: HTMLCanvasElement) => Promise<string | null>;

interface NativeDetector {
  detect(source: HTMLCanvasElement): Promise<{ rawValue: string }[]>;
}
interface NativeDetectorClass {
  new (options: { formats: string[] }): NativeDetector;
  getSupportedFormats(): Promise<string[]>;
}

const FORMATS = ['ean_13', 'ean_8', 'upc_a'];

/** Lecteur du navigateur s'il existe (Android), sinon ZXing, chargé seulement dans ce cas (iPhone, Firefox). */
export async function createReader(): Promise<Reader> {
  const Native = (globalThis as { BarcodeDetector?: NativeDetectorClass }).BarcodeDetector;
  if (Native) {
    const supported = await Native.getSupportedFormats().catch((): string[] => []);
    if (supported.includes('ean_13')) {
      const detector = new Native({ formats: FORMATS.filter((f) => supported.includes(f)) });
      return async (canvas) => (await detector.detect(canvas)).at(0)?.rawValue ?? null;
    }
  }
  return zxingReader();
}

export async function zxingReader(): Promise<Reader> {
  const { BarcodeFormat, BinaryBitmap, DecodeHintType, HTMLCanvasElementLuminanceSource, HybridBinarizer, MultiFormatReader } = await import('@zxing/library');
  const reader = new MultiFormatReader();
  reader.setHints(
    new Map<number, unknown>([
      [DecodeHintType.POSSIBLE_FORMATS, [BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A]],
      [DecodeHintType.TRY_HARDER, true],
    ]) as never,
  );
  return (canvas) => {
    try {
      return Promise.resolve(reader.decodeWithState(new BinaryBitmap(new HybridBinarizer(new HTMLCanvasElementLuminanceSource(canvas)))).getText());
    } catch {
      // ZXing signale « pas de code dans l'image » par une exception.
      return Promise.resolve(null);
    }
  };
}

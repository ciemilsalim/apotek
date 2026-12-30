/**
 * Direct ESC/POS Thermal Printer Utility
 * Tuned for 58mm (32-col, e.g. BLUEPRINT BP-LITE58 / RPP02N) & 80mm (48-col) printers.
 *
 * Supported direct ESC/POS transports:
 * 1. Web Serial API (Windows Bluetooth Classic SPP COM Port for RPP02N, or USB-Serial)
 * 2. Android RawBT Intent (Bluetooth Classic SPP RPP02N on Android Chrome)
 * 3. Web Bluetooth BLE GATT (for BLE-enabled thermal printers)
 * 4. Browser window.print() fallback (Windows USB Driver / Android Print Service)
 */

const THERMAL_SERVICE_UUIDS = [
    '000018f0-0000-1000-8000-00805f9b34fb',
    '0000ff00-0000-1000-8000-00805f9b34fb',
    '0000ffe0-0000-1000-8000-00805f9b34fb',
    'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
    '49535343-fe7d-4ae5-8fa9-9fafd205e455',
];

const ESC = 0x1b;
const GS = 0x1d;
const LF = 0x0a;

const state = {
    // Web Bluetooth (BLE)
    device: null,
    server: null,
    characteristic: null,
    // Web Serial (USB / Bluetooth Classic SPP COM Port)
    serialPort: null,
    serialBaudRate: 9600,
    // Subscribers
    listeners: new Set(),
};

export function isAndroidDevice() {
    if (typeof navigator === 'undefined') return false;
    const ua = navigator.userAgent || '';
    if (/Android|Xiaomi|Redmi|MIUI|HyperOS|Huawei|HarmonyOS|HMS/i.test(ua)) {
        return true;
    }
    // Chrome on Android/HyperOS tablets (e.g. Redmi Pad 2 Pro) in "Desktop site" mode
    // reports a Linux x86_64 UA while still having multi-touch support.
    const isTouchLinux =
        (navigator.maxTouchPoints || 0) > 1 &&
        /Linux/i.test(ua) &&
        !/Windows|Macintosh/i.test(ua);
    return isTouchLinux;
}

export function isWebBluetoothSupported() {
    return typeof navigator !== 'undefined' && 'bluetooth' in navigator;
}

export function isWebSerialSupported() {
    return typeof navigator !== 'undefined' && 'serial' in navigator;
}

export function getPrinterConnectionStatus() {
    const btConnected = Boolean(
        state.device && state.device.gatt?.connected && state.characteristic
    );
    const serialConnected = Boolean(
        state.serialPort && state.serialPort.writable
    );

    return {
        // Backward-compatible fields
        supported: isWebBluetoothSupported(),
        connected: btConnected || serialConnected,
        deviceName: serialConnected
            ? `Serial/COM (${state.serialBaudRate} bps)`
            : state.device?.name || null,
        // Detailed transport state
        btSupported: isWebBluetoothSupported(),
        btConnected,
        btDeviceName: state.device?.name || null,
        serialSupported: isWebSerialSupported(),
        serialConnected,
        serialBaudRate: state.serialBaudRate,
        isAndroid: isAndroidDevice(),
    };
}

// Alias for existing callers
export const getBluetoothPrinterStatus = getPrinterConnectionStatus;

function notifyListeners() {
    const status = getPrinterConnectionStatus();
    state.listeners.forEach((cb) => {
        try {
            cb(status);
        } catch {
            // ignore subscriber errors
        }
    });
}

export function subscribeBluetoothPrinter(callback) {
    state.listeners.add(callback);
    callback(getPrinterConnectionStatus());
    return () => state.listeners.delete(callback);
}

// =========================================================================
// 1. Web Serial API (Windows Bluetooth SPP COM Port for RPP02N / USB)
// =========================================================================
export async function connectSerialPrinter(baudRate = 9600) {
    if (!isWebSerialSupported()) {
        throw new Error(
            'Browser ini tidak mendukung Web Serial. Gunakan Google Chrome atau Microsoft Edge di Desktop (Windows) melalui localhost atau HTTPS.'
        );
    }

    if (state.serialPort) {
        await disconnectSerialPrinter();
    }

    const port = await navigator.serial.requestPort();
    await port.open({ baudRate });

    port.addEventListener('disconnect', () => {
        state.serialPort = null;
        notifyListeners();
    });

    state.serialPort = port;
    state.serialBaudRate = baudRate;
    notifyListeners();

    return getPrinterConnectionStatus();
}

export async function disconnectSerialPrinter() {
    if (state.serialPort) {
        try {
            await state.serialPort.close();
        } catch {
            // ignore close errors
        }
    }
    state.serialPort = null;
    notifyListeners();
}

async function sendRawBytesSerial(bytes) {
    if (!state.serialPort || !state.serialPort.writable) {
        throw new Error('Port Serial/COM printer belum terhubung.');
    }

    const writer = state.serialPort.writable.getWriter();
    try {
        // Send in 256-byte chunks with small pause to avoid buffer overrun on BP-LITE58
        const chunkSize = 256;
        for (let offset = 0; offset < bytes.length; offset += chunkSize) {
            await writer.write(bytes.slice(offset, offset + chunkSize));
            await new Promise((resolve) => setTimeout(resolve, 10));
        }
    } finally {
        writer.releaseLock();
    }
}

// =========================================================================
// 2. Web Bluetooth API (BLE GATT)
// =========================================================================
async function resolveWritableCharacteristic(server) {
    const services = await server.getPrimaryServices();

    // Prioritize known thermal printer GATT services over generic device services (e.g. 0x1800/0x180A)
    const sortedServices = [...services].sort((a, b) => {
        const aKnown = THERMAL_SERVICE_UUIDS.includes(a.uuid.toLowerCase()) ? 0 : 1;
        const bKnown = THERMAL_SERVICE_UUIDS.includes(b.uuid.toLowerCase()) ? 0 : 1;
        return aKnown - bKnown;
    });

    for (const service of sortedServices) {
        const characteristics = await service.getCharacteristics();
        for (const char of characteristics) {
            if (char.properties.writeWithoutResponse || char.properties.write) {
                return char;
            }
        }
    }
    throw new Error(
        'Karakteristik tulis (write) tidak ditemukan pada perangkat BLE ini.'
    );
}

export async function connectBluetoothPrinter() {
    if (!isWebBluetoothSupported()) {
        throw new Error(
            'Browser ini tidak mendukung Web Bluetooth. Gunakan Google Chrome atau Microsoft Edge via HTTPS atau localhost.'
        );
    }

    const device = await navigator.bluetooth.requestDevice({
        acceptAllDevices: true,
        optionalServices: THERMAL_SERVICE_UUIDS,
    });

    device.addEventListener('gattserverdisconnected', () => {
        state.server = null;
        state.characteristic = null;
        notifyListeners();
    });

    const server = await device.gatt.connect();
    const characteristic = await resolveWritableCharacteristic(server);

    state.device = device;
    state.server = server;
    state.characteristic = characteristic;
    notifyListeners();

    return getPrinterConnectionStatus();
}

export function disconnectBluetoothPrinter() {
    if (state.device?.gatt?.connected) {
        state.device.gatt.disconnect();
    }
    state.device = null;
    state.server = null;
    state.characteristic = null;
    notifyListeners();
}

async function sendRawBytesBle(bytes) {
    if (!state.device || !state.characteristic) {
        throw new Error('Printer BLE belum terhubung.');
    }

    if (!state.device.gatt.connected) {
        state.server = await state.device.gatt.connect();
        state.characteristic = await resolveWritableCharacteristic(state.server);
        notifyListeners();
    }

    const char = state.characteristic;
    const chunkSize = 20;
    for (let offset = 0; offset < bytes.length; offset += chunkSize) {
        const chunk = bytes.slice(offset, offset + chunkSize);
        if (char.properties.writeWithoutResponse && typeof char.writeValueWithoutResponse === 'function') {
            await char.writeValueWithoutResponse(chunk);
        } else if (typeof char.writeValueWithResponse === 'function') {
            await char.writeValueWithResponse(chunk);
        } else {
            await char.writeValue(chunk);
        }
        await new Promise((resolve) => setTimeout(resolve, 15));
    }
}

// =========================================================================
// 3. ESC/POS Receipt Builder (58mm = 32 cols / 80mm = 48 cols)
// =========================================================================
function formatRupiah(amount) {
    return 'Rp ' + Number(amount || 0).toLocaleString('id-ID');
}

function sanitizeAscii(text) {
    return String(text ?? '')
        .replace(/[–—]/g, '-')
        .replace(/×/g, 'x')
        .replace(/[^\x20-\x7E\n]/g, ' ')
        .trim();
}

function wrapText(text, width) {
    const clean = sanitizeAscii(text);
    if (!clean) return [''];
    const words = clean.split(/\s+/);
    const lines = [];
    let current = '';

    for (const word of words) {
        if (word.length > width) {
            if (current) {
                lines.push(current);
                current = '';
            }
            for (let i = 0; i < word.length; i += width) {
                lines.push(word.slice(i, i + width));
            }
            continue;
        }
        if (!current) {
            current = word;
        } else if (current.length + 1 + word.length <= width) {
            current += ' ' + word;
        } else {
            lines.push(current);
            current = word;
        }
    }
    if (current) lines.push(current);
    return lines;
}

function formatLeftRight(left, right, width) {
    const l = sanitizeAscii(left);
    const r = sanitizeAscii(right);
    const minGap = 1;
    if (l.length + r.length + minGap <= width) {
        return l + ' '.repeat(width - l.length - r.length) + r;
    }
    const maxLeft = Math.max(1, width - r.length - minGap);
    return l.slice(0, maxLeft) + ' ' + r;
}

export function buildEscPosReceipt(sale, pharmacy, paperSize = '58mm') {
    const width = paperSize === '80mm' ? 48 : 32;
    const divider = '-'.repeat(width);
    const encoder = new TextEncoder();
    const buffer = [];

    const pushBytes = (...arr) => buffer.push(...arr);
    const pushText = (str) => {
        const encoded = encoder.encode(str);
        for (let i = 0; i < encoded.length; i++) {
            buffer.push(encoded[i]);
        }
    };
    const pushLine = (str = '') => {
        pushText(str);
        buffer.push(LF);
    };

    // Initialize printer (no cash drawer kick - BP-LITE58 has no RJ11 port)
    pushBytes(ESC, 0x40);

    // Header (Centered)
    pushBytes(ESC, 0x61, 0x01);
    pushBytes(ESC, 0x45, 0x01);
    pushBytes(GS, 0x21, 0x01);
    for (const line of wrapText((pharmacy?.name || 'APOTEK SEHAT').toUpperCase(), width)) {
        pushLine(line);
    }
    pushBytes(GS, 0x21, 0x00);
    pushBytes(ESC, 0x45, 0x00);

    if (pharmacy?.tagline) {
        for (const line of wrapText(pharmacy.tagline, width)) {
            pushLine(line);
        }
    }
    for (const line of wrapText(pharmacy?.address || 'Jl. Farmasi Sehat No. 88', width)) {
        pushLine(line);
    }
    if (pharmacy?.phone) {
        pushLine(sanitizeAscii(`Telp: ${pharmacy.phone}`).slice(0, width));
    }

    pushBytes(ESC, 0x45, 0x01);
    pushLine(sanitizeAscii(sale.invoice_number));
    pushBytes(ESC, 0x45, 0x00);
    pushLine(sanitizeAscii(new Date(sale.created_at).toLocaleString('id-ID')));
    pushLine(divider);

    // Metadata (Left Aligned)
    pushBytes(ESC, 0x61, 0x00);
    pushLine(formatLeftRight('Kasir:', sale.user?.name || '-', width));
    pushLine(formatLeftRight('Pelanggan:', sale.customer_name || 'Umum', width));
    if (sale.prescription) {
        pushLine(formatLeftRight('No. Resep:', sale.prescription.prescription_number || '-', width));
        pushLine(formatLeftRight('Dokter:', sale.prescription.doctor_name || '-', width));
    }
    pushLine(formatLeftRight('Bayar:', String(sale.payment_method || 'CASH').toUpperCase(), width));
    pushLine(divider);

    // Items
    const items = sale.items || [];
    for (const item of items) {
        for (const line of wrapText(item.medicine_name, width)) {
            pushLine(line);
        }
        const hasMultiUnit = item.sold_quantity && Number(item.conversion_quantity) > 1;
        const qtyDetail = hasMultiUnit
            ? `${Number(item.sold_quantity)} ${item.sold_unit || item.unit || ''} x ${Number(item.sold_unit_price || item.price || 0).toLocaleString('id-ID')}`
            : `${item.quantity} ${item.unit || ''} x ${Number(item.price || 0).toLocaleString('id-ID')}`;
        const subTotal = Number(item.subtotal || 0).toLocaleString('id-ID');
        pushLine(formatLeftRight(qtyDetail, subTotal, width));
    }
    pushLine(divider);

    // Totals
    pushLine(formatLeftRight('Subtotal:', Number(sale.subtotal || 0).toLocaleString('id-ID'), width));
    if (Number(sale.discount || 0) > 0) {
        pushLine(formatLeftRight('Diskon:', '-' + Number(sale.discount).toLocaleString('id-ID'), width));
    }

    pushBytes(ESC, 0x45, 0x01);
    pushLine(formatLeftRight('TOTAL:', formatRupiah(sale.total_amount), width));
    pushBytes(ESC, 0x45, 0x00);

    pushLine(formatLeftRight('Bayar:', formatRupiah(sale.cash_paid), width));
    pushLine(formatLeftRight('Kembali:', formatRupiah(sale.change_amount), width));
    pushLine(divider);

    // Footer (Centered)
    pushBytes(ESC, 0x61, 0x01);
    if (pharmacy?.receipt_footer) {
        for (const rawLine of String(pharmacy.receipt_footer).split('\n')) {
            for (const line of wrapText(rawLine, width)) {
                pushLine(line);
            }
        }
    } else {
        pushLine('Terima kasih atas kunjungan Anda');
        pushLine('Semoga lekas sembuh!');
        pushLine('Struk pembayaran yang sah');
    }

    // Feed 4 lines past tear bar
    pushBytes(ESC, 0x64, 0x04);

    return new Uint8Array(buffer);
}

function uint8ToBase64(bytes) {
    let binary = '';
    for (let i = 0; i < bytes.length; i++) {
        binary += String.fromCharCode(bytes[i]);
    }
    return btoa(binary);
}

export function printReceiptViaRawBT(sale, pharmacy, paperSize = '58mm') {
    const bytes = buildEscPosReceipt(sale, pharmacy, paperSize);
    const base64 = uint8ToBase64(bytes);
    window.location.href = `rawbt:base64,${base64}`;
}

export function printTestViaRawBT(pharmacy, paperSize = '58mm') {
    const sampleSale = {
        invoice_number: 'TES-BP-LITE58',
        created_at: new Date().toISOString(),
        customer_name: 'Tes Koneksi RPP02N',
        payment_method: 'cash',
        subtotal: 15000,
        discount: 0,
        total_amount: 15000,
        cash_paid: 20000,
        change_amount: 5000,
        user: { name: 'Admin' },
        items: [
            {
                medicine_name: 'Paracetamol 500mg (Tes)',
                quantity: 2,
                unit: 'Strip',
                price: 7500,
                subtotal: 15000,
            },
        ],
    };
    printReceiptViaRawBT(sampleSale, pharmacy, paperSize);
}

export async function printReceiptViaBluetooth(sale, pharmacy, paperSize = '58mm') {
    const bytes = buildEscPosReceipt(sale, pharmacy, paperSize);
    if (state.serialPort && state.serialPort.writable) {
        await sendRawBytesSerial(bytes);
        return;
    }
    await sendRawBytesBle(bytes);
}

export async function printTestViaBluetooth(pharmacy, paperSize = '58mm') {
    const sampleSale = {
        invoice_number: 'TES-BP-LITE58',
        created_at: new Date().toISOString(),
        customer_name: 'Tes Koneksi RPP02N',
        payment_method: 'cash',
        subtotal: 15000,
        discount: 0,
        total_amount: 15000,
        cash_paid: 20000,
        change_amount: 5000,
        user: { name: 'Admin' },
        items: [
            {
                medicine_name: 'Paracetamol 500mg (Tes)',
                quantity: 2,
                unit: 'Strip',
                price: 7500,
                subtotal: 15000,
            },
        ],
    };
    await printReceiptViaBluetooth(sampleSale, pharmacy, paperSize);
}

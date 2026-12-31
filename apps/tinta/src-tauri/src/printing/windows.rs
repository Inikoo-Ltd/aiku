use std::path::Path;

use windows::core::{Interface, HSTRING, PCWSTR, PWSTR};
use windows::Data::Pdf::{PdfDocument, PdfPage};
use windows::Storage::Streams::{DataWriter, InMemoryRandomAccessStream};
use windows::Win32::Foundation::HMODULE;
use windows::Win32::Graphics::Direct2D::Common::{D2D1_ALPHA_MODE_IGNORE, D2D1_COLOR_F, D2D1_PIXEL_FORMAT, D2D_COLOR_F, D2D_SIZE_U};
use windows::Win32::Graphics::Direct2D::{
    D2D1CreateDevice, ID2D1DeviceContext, D2D1_BITMAP_OPTIONS, D2D1_BITMAP_OPTIONS_CANNOT_DRAW, D2D1_BITMAP_OPTIONS_CPU_READ, D2D1_BITMAP_OPTIONS_TARGET,
    D2D1_BITMAP_PROPERTIES1, D2D1_DEVICE_CONTEXT_OPTIONS_NONE, D2D1_MAP_OPTIONS_READ,
};
use windows::Win32::Graphics::Direct3D::D3D_DRIVER_TYPE_WARP;
use windows::Win32::Graphics::Direct3D11::{D3D11CreateDevice, D3D11_CREATE_DEVICE_BGRA_SUPPORT, D3D11_SDK_VERSION};
use windows::Win32::Graphics::Dxgi::Common::DXGI_FORMAT_B8G8R8A8_UNORM;
use windows::Win32::Graphics::Dxgi::IDXGIDevice;
use windows::Win32::Graphics::Gdi::{
    CreateDCW, DeleteDC, GetDeviceCaps, SetStretchBltMode, StretchDIBits, BITMAPINFO, BITMAPINFOHEADER, BITSPIXEL, BI_RGB, COLORONCOLOR, DEVMODEW,
    DIB_RGB_COLORS, DM_IN_BUFFER, DM_ORIENTATION, DM_OUT_BUFFER, DM_PAPERLENGTH, DM_PAPERSIZE, DM_PAPERWIDTH, GET_DEVICE_CAPS_INDEX, HDC, HORZRES,
    LOGPIXELSX, LOGPIXELSY, PHYSICALHEIGHT, PHYSICALOFFSETX, PHYSICALOFFSETY, PHYSICALWIDTH, RGBQUAD, SRCCOPY, VERTRES,
};
use windows::Win32::Graphics::Printing::{
    ClosePrinter, DocumentPropertiesW, EnumPrintersW, GetDefaultPrinterW, GetPrinterW, OpenPrinterW, PRINTER_ATTRIBUTE_WORK_OFFLINE,
    PRINTER_ENUM_CONNECTIONS, PRINTER_ENUM_LOCAL, PRINTER_HANDLE, PRINTER_INFO_2W, PRINTER_INFO_4W, PRINTER_STATUS_DOOR_OPEN, PRINTER_STATUS_ERROR,
    PRINTER_STATUS_NOT_AVAILABLE, PRINTER_STATUS_OFFLINE, PRINTER_STATUS_PAPER_JAM, PRINTER_STATUS_PAPER_OUT, PRINTER_STATUS_PAPER_PROBLEM,
    PRINTER_STATUS_USER_INTERVENTION,
};
use windows::Win32::System::WinRT::Pdf::{IPdfRendererNative, PdfCreateRenderer, PDF_RENDER_PARAMS};
use windows::Win32::Storage::Xps::{
    AbortDoc, DeviceCapabilitiesW, EndDoc, EndPage, StartDocW, StartPage, DC_COLORDEVICE, DC_PAPERNAMES, DC_PAPERS, DC_PAPERSIZE, DOCINFOW,
    PRINTER_DEVICE_CAPABILITIES,
};

use super::{InstalledPrinter, Outcome, Paper, PrintRequest, Problem};

const PAPER_NAME_LENGTH: usize = 64;
const LABEL_PRINTER_DPI: i32 = 305;
const SHARP_ENOUGH_DPI: i32 = 300;
const BLACK_BELOW: u32 = 128;
const PIXELS_PER_INCH_OF_A_PAGE: f64 = 96.0;
const WHITE: D2D1_COLOR_F = D2D1_COLOR_F { r: 1.0, g: 1.0, b: 1.0, a: 1.0 };
const BYTES_PER_PIXEL: usize = 4;
const LANDSCAPE: i16 = 2;
const PORTRAIT: i16 = 1;

fn text_of(units: &[u16]) -> String {
    let end = units.iter().position(|unit| *unit == 0).unwrap_or(units.len());
    String::from_utf16_lossy(&units[..end])
}

pub fn names() -> Vec<String> {
    let kinds = PRINTER_ENUM_LOCAL | PRINTER_ENUM_CONNECTIONS;
    let (mut needed, mut count) = (0, 0);
    unsafe {
        let _ = EnumPrintersW(kinds, PCWSTR::null(), 4, None, &mut needed, &mut count);
        if needed == 0 {
            return Vec::new();
        }
        let mut buffer = aligned(needed as usize);
        if EnumPrintersW(kinds, PCWSTR::null(), 4, Some(bytes_of(&mut buffer)), &mut needed, &mut count).is_err() {
            return Vec::new();
        }
        let printers = std::slice::from_raw_parts(buffer.as_ptr().cast::<PRINTER_INFO_4W>(), count as usize);
        printers.iter().filter_map(|printer| printer.pPrinterName.to_string().ok()).collect()
    }
}

pub fn installed() -> Vec<InstalledPrinter> {
    let default = default_printer();
    names()
        .into_iter()
        .map(|name| InstalledPrinter { is_default: default.as_deref() == Some(name.as_str()), papers: papers_of(&name).into_iter().map(|(_, paper)| paper).collect(), name })
        .collect()
}

fn default_printer() -> Option<String> {
    let mut length = 0;
    unsafe {
        let _ = GetDefaultPrinterW(None, &mut length);
        let mut name = vec![0u16; length as usize];
        GetDefaultPrinterW(Some(PWSTR(name.as_mut_ptr())), &mut length).as_bool().then(|| text_of(&name))
    }
}

fn capability(printer: &HSTRING, asked: PRINTER_DEVICE_CAPABILITIES, output: Option<PWSTR>) -> usize {
    unsafe { DeviceCapabilitiesW(printer, PCWSTR::null(), asked, output, None) }.max(0) as usize
}

fn papers_of(name: &str) -> Vec<(i16, Paper)> {
    let printer = HSTRING::from(name);
    let count = capability(&printer, DC_PAPERS, None);
    if count == 0 || capability(&printer, DC_PAPERNAMES, None) != count || capability(&printer, DC_PAPERSIZE, None) != count {
        return Vec::new();
    }
    let mut ids = vec![0i16; count];
    let mut names = vec![0u16; count * PAPER_NAME_LENGTH];
    let mut sizes = vec![[0i32; 2]; count];
    capability(&printer, DC_PAPERS, Some(PWSTR(ids.as_mut_ptr().cast())));
    capability(&printer, DC_PAPERNAMES, Some(PWSTR(names.as_mut_ptr())));
    capability(&printer, DC_PAPERSIZE, Some(PWSTR(sizes.as_mut_ptr().cast())));
    let size = |tenths: i32| u32::try_from(tenths).ok().filter(|tenths| *tenths > 0);
    ids.into_iter()
        .zip(names.chunks(PAPER_NAME_LENGTH))
        .zip(sizes)
        .map(|((id, name), [width, height])| (id, Paper { name: text_of(name), width: size(width), height: size(height) }))
        .filter(|(_, paper)| !paper.name.is_empty())
        .collect()
}

struct Printer(PRINTER_HANDLE);

impl Printer {
    fn open(name: &str) -> Option<Self> {
        let mut handle = PRINTER_HANDLE::default();
        unsafe { OpenPrinterW(&HSTRING::from(name), &mut handle, None) }.ok()?;
        Some(Self(handle))
    }
}

impl Drop for Printer {
    fn drop(&mut self) {
        let _ = unsafe { ClosePrinter(self.0) };
    }
}

fn aligned(bytes: usize) -> Vec<u64> {
    vec![0u64; bytes.div_ceil(8)]
}

fn bytes_of(buffer: &mut [u64]) -> &mut [u8] {
    unsafe { std::slice::from_raw_parts_mut(buffer.as_mut_ptr().cast(), buffer.len() * 8) }
}

pub fn problem_of(name: &str) -> Option<Problem> {
    let Some(printer) = Printer::open(name) else {
        return Some(Problem::PrinterGone);
    };
    let mut needed = 0;
    let (status, attributes) = unsafe {
        let _ = GetPrinterW(printer.0, 2, None, &mut needed);
        if needed == 0 {
            return None;
        }
        let mut buffer = aligned(needed as usize);
        GetPrinterW(printer.0, 2, Some(bytes_of(&mut buffer)), &mut needed).ok()?;
        let info = &*buffer.as_ptr().cast::<PRINTER_INFO_2W>();
        (info.Status, info.Attributes)
    };
    if status & (PRINTER_STATUS_PAPER_OUT | PRINTER_STATUS_PAPER_PROBLEM) != 0 {
        return Some(Problem::OutOfPaper);
    }
    let is_off = status & (PRINTER_STATUS_OFFLINE | PRINTER_STATUS_NOT_AVAILABLE) != 0 || attributes & PRINTER_ATTRIBUTE_WORK_OFFLINE != 0;
    if is_off {
        return Some(Problem::PrinterOff);
    }
    let needs_a_hand = PRINTER_STATUS_ERROR | PRINTER_STATUS_DOOR_OPEN | PRINTER_STATUS_PAPER_JAM | PRINTER_STATUS_USER_INTERVENTION;
    (status & needs_a_hand != 0).then_some(Problem::PrinterRefused)
}

struct Canvas {
    dc: HDC,
    is_black_only: bool,
}

impl Drop for Canvas {
    fn drop(&mut self) {
        let _ = unsafe { DeleteDC(self.dc) };
    }
}

impl Canvas {
    fn open(name: &str, paper: Option<&str>, is_page_wide: bool) -> Option<Self> {
        let printer_name = HSTRING::from(name);
        let mut setup = setup_of(name)?;
        let paper_id = paper.and_then(|wanted| papers_of(name).into_iter().find(|(_, paper)| paper.name == wanted)).map(|(id, _)| id);
        if let Some(id) = paper_id {
            let devmode = unsafe { &mut *setup.as_mut_ptr().cast::<DEVMODEW>() };
            devmode.dmFields |= DM_PAPERSIZE;
            devmode.dmFields &= !(DM_PAPERLENGTH | DM_PAPERWIDTH);
            devmode.Anonymous1.Anonymous1.dmPaperSize = id;
            setup = checked_setup(name, setup)?;
        }
        let is_black_only = capability(&printer_name, DC_COLORDEVICE, None) != 1;
        let canvas = Self { dc: open_dc(&printer_name, &setup)?, is_black_only };
        if canvas.is_paper_wide() == is_page_wide {
            return Some(canvas);
        }
        let devmode = unsafe { &mut *setup.as_mut_ptr().cast::<DEVMODEW>() };
        let orientation = unsafe { devmode.Anonymous1.Anonymous1.dmOrientation };
        devmode.dmFields |= DM_ORIENTATION;
        devmode.Anonymous1.Anonymous1.dmOrientation = if orientation == LANDSCAPE { PORTRAIT } else { LANDSCAPE };
        let turned = checked_setup(name, setup).and_then(|setup| open_dc(&printer_name, &setup));
        Some(turned.map_or(canvas, |dc| Self { dc, is_black_only }))
    }

    fn cap(&self, index: GET_DEVICE_CAPS_INDEX) -> i32 {
        unsafe { GetDeviceCaps(Some(self.dc), index) }
    }

    fn is_paper_wide(&self) -> bool {
        self.cap(PHYSICALWIDTH) > self.cap(PHYSICALHEIGHT)
    }

    fn is_label_printer(&self) -> bool {
        self.cap(LOGPIXELSX) <= LABEL_PRINTER_DPI && (self.is_black_only || self.cap(BITSPIXEL) == 1)
    }
}

fn setup_of(name: &str) -> Option<Vec<u64>> {
    let printer = Printer::open(name)?;
    let printer_name = HSTRING::from(name);
    unsafe {
        let size = DocumentPropertiesW(None, printer.0, &printer_name, None, None, 0);
        let mut setup = aligned(usize::try_from(size).ok().filter(|size| *size > 0)?);
        (DocumentPropertiesW(None, printer.0, &printer_name, Some(setup.as_mut_ptr().cast()), None, DM_OUT_BUFFER.0) >= 0).then_some(setup)
    }
}

fn checked_setup(name: &str, wanted: Vec<u64>) -> Option<Vec<u64>> {
    let printer = Printer::open(name)?;
    let mut setup = wanted.clone();
    let answer = unsafe {
        DocumentPropertiesW(None, printer.0, &HSTRING::from(name), Some(setup.as_mut_ptr().cast()), Some(wanted.as_ptr().cast()), (DM_IN_BUFFER | DM_OUT_BUFFER).0)
    };
    (answer >= 0).then_some(setup)
}

fn open_dc(printer: &HSTRING, setup: &[u64]) -> Option<HDC> {
    let dc = unsafe { CreateDCW(windows::core::w!("WINSPOOL"), printer, PCWSTR::null(), Some(setup.as_ptr().cast())) };
    (!dc.is_invalid()).then_some(dc)
}

struct Place {
    left: i32,
    top: i32,
    width: i32,
    height: i32,
}

fn place_on(canvas: &Canvas, page: (f64, f64), is_shrunk_to_fit: bool) -> Place {
    let wide = page.0 / PIXELS_PER_INCH_OF_A_PAGE * f64::from(canvas.cap(LOGPIXELSX));
    let high = page.1 / PIXELS_PER_INCH_OF_A_PAGE * f64::from(canvas.cap(LOGPIXELSY));
    let (room_wide, room_high) = (f64::from(canvas.cap(HORZRES)), f64::from(canvas.cap(VERTRES)));
    let scale = (room_wide / wide).min(room_high / high);
    if is_shrunk_to_fit && scale < 1.0 {
        let (width, height) = (wide * scale, high * scale);
        return Place { left: ((room_wide - width) / 2.0) as i32, top: ((room_high - height) / 2.0) as i32, width: width.round() as i32, height: height.round() as i32 };
    }
    Place { left: -canvas.cap(PHYSICALOFFSETX), top: -canvas.cap(PHYSICALOFFSETY), width: wide.round() as i32, height: high.round() as i32 }
}

struct Picture {
    header: BITMAPINFOHEADER,
    colours: [RGBQUAD; 2],
    pixels: Vec<u8>,
}

#[repr(C)]
struct PictureInfo {
    header: BITMAPINFOHEADER,
    colours: [RGBQUAD; 2],
}

fn open_pdf(pdf: &[u8]) -> windows::core::Result<PdfDocument> {
    let stream = InMemoryRandomAccessStream::new()?;
    let writer = DataWriter::CreateDataWriter(&stream)?;
    writer.WriteBytes(pdf)?;
    writer.StoreAsync()?.join()?;
    writer.DetachStream()?;
    stream.Seek(0)?;
    PdfDocument::LoadFromStreamAsync(&stream)?.join()
}

struct SoftwarePen {
    context: ID2D1DeviceContext,
    renderer: IPdfRendererNative,
}

impl SoftwarePen {
    fn new() -> windows::core::Result<Self> {
        unsafe {
            let mut device = None;
            D3D11CreateDevice(None, D3D_DRIVER_TYPE_WARP, HMODULE::default(), D3D11_CREATE_DEVICE_BGRA_SUPPORT, None, D3D11_SDK_VERSION, Some(&mut device), None, None)?;
            let device: IDXGIDevice = device.ok_or_else(windows::core::Error::empty)?.cast()?;
            let context = D2D1CreateDevice(&device, None)?.CreateDeviceContext(D2D1_DEVICE_CONTEXT_OPTIONS_NONE)?;
            Ok(Self { context, renderer: PdfCreateRenderer(&device)? })
        }
    }

    fn draw(&self, page: &PdfPage, width: u32, height: u32) -> windows::core::Result<Vec<u8>> {
        let size = D2D_SIZE_U { width, height };
        let properties = |options: D2D1_BITMAP_OPTIONS| D2D1_BITMAP_PROPERTIES1 {
            pixelFormat: D2D1_PIXEL_FORMAT { format: DXGI_FORMAT_B8G8R8A8_UNORM, alphaMode: D2D1_ALPHA_MODE_IGNORE },
            dpiX: 96.0,
            dpiY: 96.0,
            bitmapOptions: options,
            ..Default::default()
        };
        let look = PDF_RENDER_PARAMS { DestinationWidth: width, DestinationHeight: height, BackgroundColor: D2D_COLOR_F { r: WHITE.r, g: WHITE.g, b: WHITE.b, a: WHITE.a }, IgnoreHighContrast: true, ..Default::default() };
        unsafe {
            let drawn = self.context.CreateBitmap(size, None, 0, &properties(D2D1_BITMAP_OPTIONS_TARGET))?;
            self.context.SetTarget(&drawn);
            self.context.BeginDraw();
            self.context.Clear(Some(&WHITE));
            let answer = self.renderer.RenderPageToDeviceContext(page, &self.context, Some(&look));
            self.context.EndDraw(None, None)?;
            self.context.SetTarget(None);
            answer?;

            let read = self.context.CreateBitmap(size, None, 0, &properties(D2D1_BITMAP_OPTIONS_CPU_READ | D2D1_BITMAP_OPTIONS_CANNOT_DRAW))?;
            read.CopyFromBitmap(None, &drawn, None)?;
            let mapped = read.Map(D2D1_MAP_OPTIONS_READ)?;
            let row_length = width as usize * BYTES_PER_PIXEL;
            let pixels = (0..height as usize).flat_map(|row| std::slice::from_raw_parts(mapped.bits.add(row * mapped.pitch as usize), row_length)).copied().collect();
            read.Unmap()?;
            Ok(pixels)
        }
    }
}

fn picture_from(pixels: Vec<u8>, width: u32, height: u32, is_black_only: bool) -> Picture {
    let columns = width as usize;
    let mut header = BITMAPINFOHEADER {
        biSize: size_of::<BITMAPINFOHEADER>() as u32,
        biWidth: width as i32,
        biHeight: -(height as i32),
        biPlanes: 1,
        biBitCount: 32,
        biCompression: BI_RGB.0,
        ..Default::default()
    };
    let white = RGBQUAD { rgbBlue: 255, rgbGreen: 255, rgbRed: 255, rgbReserved: 0 };
    let colours = [RGBQUAD::default(), white];
    if !is_black_only {
        return Picture { header, colours, pixels };
    }
    header.biBitCount = 1;
    let row_length = columns.div_ceil(32) * 4;
    let mut dots = vec![0u8; row_length * height as usize];
    for (row, line) in dots.chunks_mut(row_length).zip(pixels.chunks(columns * BYTES_PER_PIXEL)) {
        for (column, dot) in line.chunks(BYTES_PER_PIXEL).enumerate() {
            let light = (u32::from(dot[0]) * 11 + u32::from(dot[1]) * 59 + u32::from(dot[2]) * 30) / 100;
            if light >= BLACK_BELOW {
                row[column / 8] |= 0x80 >> (column % 8);
            }
        }
    }
    Picture { header, colours, pixels: dots }
}

fn put(canvas: &Canvas, picture: &Picture, place: &Place) -> bool {
    let info = PictureInfo { header: picture.header, colours: picture.colours };
    unsafe {
        SetStretchBltMode(canvas.dc, COLORONCOLOR);
        let lines = StretchDIBits(
            canvas.dc,
            place.left,
            place.top,
            place.width,
            place.height,
            0,
            0,
            picture.header.biWidth,
            picture.header.biHeight.abs(),
            Some(picture.pixels.as_ptr().cast()),
            (&raw const info).cast::<BITMAPINFO>(),
            DIB_RGB_COLORS,
            SRCCOPY,
        );
        lines > 0
    }
}

fn page_size(page: &PdfPage) -> Option<(f64, f64)> {
    let size = page.Size().ok()?;
    (size.Width > 0.0 && size.Height > 0.0).then_some((f64::from(size.Width), f64::from(size.Height)))
}

fn prepare(pen: &SoftwarePen, canvas: &Canvas, page: &PdfPage, is_shrunk_to_fit: bool) -> Option<(Picture, Place)> {
    let place = place_on(canvas, page_size(page)?, is_shrunk_to_fit);
    let dpi = canvas.cap(LOGPIXELSX).max(canvas.cap(LOGPIXELSY));
    let divisor = if dpi > LABEL_PRINTER_DPI { (dpi + SHARP_ENOUGH_DPI - 1) / SHARP_ENOUGH_DPI } else { 1 };
    let size = |length: i32| u32::try_from((length / divisor).max(1)).unwrap_or(1);
    let (width, height) = (size(place.width), size(place.height));
    let pixels = pen.draw(page, width, height).ok()?;
    Some((picture_from(pixels, width, height, canvas.is_label_printer()), place))
}

pub fn print(request: &PrintRequest) -> Outcome {
    print_on(request, None)
}

pub fn print_to_file(request: &PrintRequest, file: &Path) -> Outcome {
    print_on(request, Some(&HSTRING::from(file.as_os_str())))
}

fn print_on(request: &PrintRequest, file: Option<&HSTRING>) -> Outcome {
    let Ok(document) = open_pdf(&request.pdf) else {
        return Outcome::NotPrinted(Problem::Unreadable);
    };
    let pages: Vec<PdfPage> = (0..document.PageCount().unwrap_or(0)).filter_map(|number| document.GetPage(number).ok()).collect();
    let Some(first_size) = pages.first().and_then(page_size) else {
        return Outcome::NotPrinted(Problem::Unreadable);
    };
    let Some(canvas) = Canvas::open(&request.printer, request.paper.as_deref(), first_size.0 > first_size.1) else {
        return Outcome::NotPrinted(Problem::PrinterRefused);
    };
    let Ok(pen) = SoftwarePen::new() else {
        return Outcome::NotPrinted(Problem::PrinterRefused);
    };
    let Some(first) = prepare(&pen, &canvas, &pages[0], request.is_shrunk_to_fit) else {
        return Outcome::NotPrinted(Problem::Unreadable);
    };

    let title = HSTRING::from(request.title.as_str());
    let document_info = DOCINFOW {
        cbSize: size_of::<DOCINFOW>() as i32,
        lpszDocName: PCWSTR(title.as_ptr()),
        lpszOutput: file.map_or(PCWSTR::null(), |file| PCWSTR(file.as_ptr())),
        ..Default::default()
    };
    if unsafe { StartDocW(canvas.dc, &document_info) } <= 0 {
        return Outcome::NotPrinted(Problem::PrinterRefused);
    }
    let mut first = Some(first);
    for (number, page) in pages.iter().enumerate() {
        let prepared = first.take().or_else(|| prepare(&pen, &canvas, page, request.is_shrunk_to_fit));
        let is_on_paper = prepared.is_some_and(|(picture, place)| unsafe { StartPage(canvas.dc) > 0 && put(&canvas, &picture, &place) && EndPage(canvas.dc) > 0 });
        if !is_on_paper {
            unsafe { AbortDoc(canvas.dc) };
            return if number == 0 { Outcome::NotPrinted(Problem::PrinterRefused) } else { Outcome::Unsure };
        }
    }
    if unsafe { EndDoc(canvas.dc) } > 0 {
        Outcome::Printed
    } else {
        Outcome::Unsure
    }
}

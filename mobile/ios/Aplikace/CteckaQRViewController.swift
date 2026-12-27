import AVFoundation
import UIKit

/// Čtečka QR kódu z plakátu, vývěsky nebo stránky Aplikace do telefonu na webu domu. Obraz se nikam neukládá ani neposílá.
final class CteckaQRViewController: UIViewController, AVCaptureMetadataOutputObjectsDelegate {
    private let nalezeno: (URL) -> Void
    private let session = AVCaptureSession()
    private let fronta = DispatchQueue(label: "cz.spolecnyweb.app.ctecka")
    private let zprava = Prvky.text("Namiřte fotoaparát na QR kód z plakátu ve vchodu nebo z webu domu.", .body, barva: .white)
    private var nahled: AVCaptureVideoPreviewLayer?
    private var otoceni: AVCaptureDevice.RotationCoordinator?
    private var hotovo = false

    init(nalezeno: @escaping (URL) -> Void) {
        self.nalezeno = nalezeno
        super.init(nibName: nil, bundle: nil)
    }
    @available(*, unavailable) required init?(coder: NSCoder) { fatalError("Jen z kódu") }

    override func viewDidLoad() {
        super.viewDidLoad()
        title = "QR kód"
        view.backgroundColor = .black
        Task {
            guard await AVCaptureDevice.requestAccess(for: .video) else {
                bezKamery("Aplikace nemá povolený fotoaparát. Povolte ho v Nastavení, nebo napište adresu webu ručně.", nastaveni: true)
                return
            }
            spust()
        }
    }

    private func spust() {
        guard let kamera = AVCaptureDevice.default(for: .video), let vstup = try? AVCaptureDeviceInput(device: kamera), session.canAddInput(vstup) else {
            bezKamery("Fotoaparát není k dispozici. Napište adresu webu ručně.", nastaveni: false)
            return
        }
        session.addInput(vstup)
        let vystup = AVCaptureMetadataOutput()
        guard session.canAddOutput(vystup) else { bezKamery("Fotoaparát není k dispozici. Napište adresu webu ručně.", nastaveni: false); return }
        session.addOutput(vystup)
        vystup.setMetadataObjectsDelegate(self, queue: .main)
        vystup.metadataObjectTypes = vystup.availableMetadataObjectTypes.contains(.qr) ? [.qr] : []

        let l = AVCaptureVideoPreviewLayer(session: session)
        l.videoGravity = .resizeAspectFill
        view.layer.insertSublayer(l, at: 0)
        nahled = l
        otoceni = AVCaptureDevice.RotationCoordinator(device: kamera, previewLayer: l)

        zprava.textAlignment = .center
        let pruh = UIView()
        pruh.backgroundColor = UIColor.black.withAlphaComponent(0.7)
        pruh.translatesAutoresizingMaskIntoConstraints = false
        zprava.translatesAutoresizingMaskIntoConstraints = false
        pruh.addSubview(zprava)
        view.addSubview(pruh)
        NSLayoutConstraint.activate([
            pruh.leadingAnchor.constraint(equalTo: view.leadingAnchor), pruh.trailingAnchor.constraint(equalTo: view.trailingAnchor), pruh.bottomAnchor.constraint(equalTo: view.bottomAnchor),
            zprava.topAnchor.constraint(equalTo: pruh.topAnchor, constant: 20), zprava.bottomAnchor.constraint(equalTo: view.safeAreaLayoutGuide.bottomAnchor, constant: -20),
            zprava.leadingAnchor.constraint(equalTo: view.safeAreaLayoutGuide.leadingAnchor, constant: 24), zprava.trailingAnchor.constraint(equalTo: view.safeAreaLayoutGuide.trailingAnchor, constant: -24)
        ])
        if kamera.hasTorch {
            let t = UIBarButtonItem(image: UIImage(systemName: "flashlight.off.fill"), primaryAction: UIAction { a in
                guard (try? kamera.lockForConfiguration()) != nil else { return }
                kamera.torchMode = kamera.torchMode == .on ? .off : .on
                let sviti = kamera.torchMode == .on
                kamera.unlockForConfiguration()
                (a.sender as? UIBarButtonItem)?.image = UIImage(systemName: sviti ? "flashlight.on.fill" : "flashlight.off.fill")
            })
            t.accessibilityLabel = "Svítilna"
            navigationItem.rightBarButtonItem = t
        }
        view.setNeedsLayout()
        bez { $0.startRunning() }
    }

    /// Spuštění a zastavení fotoaparátu blokuje, proto mimo hlavní vlákno.
    private func bez(_ co: @escaping (AVCaptureSession) -> Void) {
        let s = session
        fronta.async { co(s) }
    }

    private func bezKamery(_ t: String, nastaveni: Bool) {
        view.backgroundColor = .pozadi
        let l = Prvky.text(t, .body)
        l.textAlignment = .center
        var prvky: [UIView] = [l]
        if nastaveni {
            prvky.append(Prvky.tlacitko("Otevřít Nastavení", hlavni: true) {
                if let u = URL(string: UIApplication.openSettingsURLString) { UIApplication.shared.open(u) }
            })
        }
        prvky.append(Prvky.tlacitko("Napsat adresu", hlavni: false) { [weak self] in self?.navigationController?.popViewController(animated: true) })
        _ = Prvky.rolovaci(prvky, v: view, naStred: true)
    }

    override func viewDidLayoutSubviews() {
        super.viewDidLayoutSubviews()
        nahled?.frame = view.bounds
        if let u = otoceni?.videoRotationAngleForHorizonLevelPreview, let c = nahled?.connection, c.isVideoRotationAngleSupported(u) { c.videoRotationAngle = u }
    }

    override func viewWillDisappear(_ animated: Bool) {
        super.viewWillDisappear(animated)
        bez { if $0.isRunning { $0.stopRunning() } }
    }

    override func viewWillAppear(_ animated: Bool) {
        super.viewWillAppear(animated)
        if nahled != nil { bez { if !$0.isRunning { $0.startRunning() } } }
    }

    func metadataOutput(_ output: AVCaptureMetadataOutput, didOutput metadataObjects: [AVMetadataObject], from connection: AVCaptureConnection) {
        guard !hotovo, let t = metadataObjects.compactMap({ ($0 as? AVMetadataMachineReadableCodeObject)?.stringValue }).first else { return }
        guard let url = Navigace.zQR(t) else {
            let co = "Tento kód nevede na web domu. Namiřte na QR kód z plakátu ve vchodu nebo z webu domu."
            if zprava.text != co {
                zprava.text = co
                UIAccessibility.post(notification: .announcement, argument: co)
            }
            return
        }
        hotovo = true
        UINotificationFeedbackGenerator().notificationOccurred(.success)
        nalezeno(url)
    }
}

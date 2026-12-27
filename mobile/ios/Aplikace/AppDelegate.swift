import UIKit
import UserNotifications

@main
final class AppDelegate: UIResponder, UIApplicationDelegate, UNUserNotificationCenterDelegate {
    func application(_ application: UIApplication, didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?) -> Bool {
        UNUserNotificationCenter.current().delegate = self
        #if DEBUG
        if Nastaveni.proTest("testSmazat") != nil { Ulozeno.shared.dum = nil }
        if let t = Nastaveni.proTest("testDum") { Ulozeno.shared.dum = Dum(nazev: "Ukázkový dům", adresa: t) }
        if let t = Nastaveni.proTest("testDomy") {   // „název|adresa;název|adresa“, vybraný je poslední
            Ulozeno.shared.dum = nil
            for p in t.split(separator: ";").map({ $0.split(separator: "|").map(String.init) }) where p.count == 2 { Ulozeno.shared.dum = Dum(nazev: p[0], adresa: p[1]) }
        }
        #endif
        return true
    }

    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        Upozorneni.shared.prisel(token: deviceToken)
    }

    func application(_ application: UIApplication, didFailToRegisterForRemoteNotificationsWithError error: Error) {
        Upozorneni.shared.selhalo()
    }

    /// Upozornění při otevřené aplikaci se také ukáže.
    func userNotificationCenter(_ center: UNUserNotificationCenter, willPresent notification: UNNotification,
                                withCompletionHandler completionHandler: @escaping (UNNotificationPresentationOptions) -> Void) {
        completionHandler([.banner, .list, .sound, .badge])
    }

    /// Klepnutí na upozornění otevře adresu z pole url – Rozcestnik pustí jen důvěryhodné weby.
    func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse,
                                withCompletionHandler completionHandler: @escaping () -> Void) {
        let adresa = Upozorneni.adresa(response.notification.request.content.userInfo)
        DispatchQueue.main.async {
            if let adresa { Rozcestnik.shared.otevri(adresa, zUpozorneni: true) }
            completionHandler()
        }
    }
}

final class SceneDelegate: UIResponder, UIWindowSceneDelegate {
    var window: UIWindow?

    func scene(_ scene: UIScene, willConnectTo session: UISceneSession, options: UIScene.ConnectionOptions) {
        guard let s = scene as? UIWindowScene else { return }
        let w = UIWindow(windowScene: s)
        w.tintColor = .hlavni
        #if DEBUG
        if Nastaveni.proTest("testTmavy") != nil { w.overrideUserInterfaceStyle = .dark }
        #endif
        window = w
        Rozcestnik.shared.pripoj(w)
        w.makeKeyAndVisible()
        if let z = options.shortcutItem { Rozcestnik.shared.zastupce(z) }
        options.userActivities.forEach { self.scene(scene, continue: $0) }
    }

    /// Odkaz na web domu (z e-mailu, zprávy) – universal links.
    func scene(_ scene: UIScene, continue userActivity: NSUserActivity) {
        guard userActivity.activityType == NSUserActivityTypeBrowsingWeb, let u = userActivity.webpageURL else { return }
        Rozcestnik.shared.otevri(u, zUpozorneni: false)
    }

    func windowScene(_ windowScene: UIWindowScene, performActionFor shortcutItem: UIApplicationShortcutItem, completionHandler: @escaping (Bool) -> Void) {
        Rozcestnik.shared.zastupce(shortcutItem)
        completionHandler(true)
    }

    func sceneDidEnterBackground(_ scene: UIScene) {
        Prihlaseni.uchovej()
    }
}

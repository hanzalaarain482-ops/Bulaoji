plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("org.jetbrains.kotlin.plugin.compose")
}

val baseUrl: String = (project.findProperty("bjBaseUrl") as String?) ?: "https://bulaoji.hanzalaarain.online/"

android {
    namespace = "com.bulaoji.app"
    compileSdk = 35
    defaultConfig {
        minSdk = 24
        targetSdk = 35
        versionCode = 20
        versionName = "2.0"
        buildConfigField("String", "BASE_URL", "\"$baseUrl\"")
    }
    flavorDimensions += "role"
    productFlavors {
        create("customer") {
            dimension = "role"
            applicationId = "com.bulaoji.customer"
            buildConfigField("String", "ROLE", "\"customer\"")
            resValue("string", "app_name", "BulaoJi")
        }
        create("partner") {
            dimension = "role"
            applicationId = "com.bulaoji.partner"
            buildConfigField("String", "ROLE", "\"technician\"")
            resValue("string", "app_name", "BulaoJi Partner")
        }
        create("admin") {
            dimension = "role"
            applicationId = "com.bulaoji.admin"
            buildConfigField("String", "ROLE", "\"admin\"")
            resValue("string", "app_name", "BulaoJi Admin")
        }
    }
    buildTypes {
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
        debug {
            manifestPlaceholders["cleartext"] = "true"
        }
    }
    buildTypes.getByName("release").manifestPlaceholders["cleartext"] = "false"
    buildFeatures {
        compose = true
        buildConfig = true
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    kotlinOptions { jvmTarget = "17" }
    packaging { resources { excludes += "/META-INF/{AL2.0,LGPL2.1}" } }
    lint { abortOnError = false; checkReleaseBuilds = false }
}

dependencies {
    val bom = platform("androidx.compose:compose-bom:2024.12.01")
    implementation(bom)
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.compose.material:material-icons-extended")
    implementation("androidx.compose.ui:ui-tooling-preview")
    implementation("androidx.activity:activity-compose:1.9.3")
    implementation("androidx.core:core-ktx:1.15.0")
    implementation("androidx.lifecycle:lifecycle-runtime-compose:2.8.7")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.9.0")
    implementation("io.coil-kt:coil-compose:2.7.0")
    implementation("org.osmdroid:osmdroid-android:6.1.20")
}

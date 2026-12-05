import React, { useCallback, useState } from 'react';
import {
  View,
  Text,
  StyleSheet,
  ScrollView,
  TouchableOpacity,
  Alert,
  TextInput,
  Modal,
  ActivityIndicator,
  RefreshControl,
  Platform,
  Image,
} from 'react-native';
import { useFocusEffect, useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import * as DocumentPicker from 'expo-document-picker';

import { useAuth } from '../../src/context/AuthContext';
import { authService } from '../../src/services/authService';
import { COLORS, SPACING, BORDER_RADIUS, SHADOWS } from '../../src/constants/theme';
import { getApiBaseUrl, setApiBaseUrl, getDefaultApiUrl, getCurrentApiUrlSync } from '../../src/config/api';
import { disconnectEcho } from '../../src/services/echoService';

export default function ProfileScreen() {
  const router = useRouter();
  const { user, isAuthenticated, logout, addSkill, removeSkill, changePassword, refreshProfile } = useAuth();
  const [refreshing, setRefreshing] = useState(false);
  const [uploadingPhoto, setUploadingPhoto] = useState(false);

  const handlePickProfilePhoto = async () => {
    try {
      const result = await DocumentPicker.getDocumentAsync({
        type: ['image/jpeg', 'image/png', 'image/webp', 'image/*'],
        copyToCacheDirectory: true,
      });

      if (result.canceled || !result.assets || result.assets.length === 0) {
        return;
      }

      const file = result.assets[0];
      if (file.size && file.size > 5 * 1024 * 1024) {
        Alert.alert('Image Too Large', 'Please choose an image smaller than 5 MB.');
        return;
      }

      setUploadingPhoto(true);
      const res = await authService.uploadProfilePhoto(
        file.uri,
        file.name || 'profile.jpg',
        file.mimeType || 'image/jpeg'
      );

      if (res.success) {
        await refreshProfile();
        Alert.alert('Updated', 'Your profile photo has been updated.');
      } else {
        Alert.alert('Upload Failed', res.message || 'Could not update profile photo.');
      }
    } catch (err: any) {
      Alert.alert('Error', err?.message || 'Unable to select photo.');
    } finally {
      setUploadingPhoto(false);
    }
  };

  useFocusEffect(
    useCallback(() => {
      if (isAuthenticated) {
        void refreshProfile();
      }
    }, [isAuthenticated, refreshProfile])
  );

  const onRefresh = async () => {
    setRefreshing(true);
    try {
      await refreshProfile();
    } finally {
      setRefreshing(false);
    }
  };

  // Settings modal
  const [settingsModalVisible, setSettingsModalVisible] = useState(false);
  const [customApiUrl, setCustomApiUrl] = useState('');

  // Add skill modal
  const [skillModalVisible, setSkillModalVisible] = useState(false);
  const [newSkillText, setNewSkillText] = useState('');
  const [addingSkill, setAddingSkill] = useState(false);

  // Change password modal
  const [passwordModalVisible, setPasswordModalVisible] = useState(false);
  const [currentPass, setCurrentPass] = useState('');
  const [newPass, setNewPass] = useState('');
  const [confirmPass, setConfirmPass] = useState('');
  const [showPasswords, setShowPasswords] = useState(false);
  const [changingPass, setChangingPass] = useState(false);

  const openSettings = async () => {
    const current = await getApiBaseUrl();
    setCustomApiUrl(current);
    setSettingsModalVisible(true);
  };

  const handleSaveApiUrl = async () => {
    if (customApiUrl.trim()) {
      await setApiBaseUrl(customApiUrl.trim());
      disconnectEcho();
      Alert.alert('API Updated', `Base URL set to: ${customApiUrl.trim()}`);
      setSettingsModalVisible(false);
    }
  };

  const handleResetApiUrl = async () => {
    const defaultUrl = getDefaultApiUrl();
    await setApiBaseUrl(defaultUrl);
    disconnectEcho();
    setCustomApiUrl(defaultUrl);
    Alert.alert('API Reset', `Base URL reset to default: ${defaultUrl}`);
    setSettingsModalVisible(false);
  };

  const renderSettingsModal = () => (
    <Modal visible={settingsModalVisible} transparent animationType="slide" onRequestClose={() => setSettingsModalVisible(false)}>
      <View style={styles.modalOverlay}>
        <View style={styles.modalContent}>
          <Text style={styles.modalTitle}>Backend API Settings</Text>
          <Text style={styles.modalSubtitle}>
            When using Expo Go on a mobile phone, point to your computer's local IP (e.g. http://192.168.100.9:8000/api).
          </Text>
          <TextInput
            style={styles.input}
            value={customApiUrl}
            onChangeText={setCustomApiUrl}
            placeholder="http://192.168.100.9:8000/api"
            placeholderTextColor={COLORS.slate400}
            autoCapitalize="none"
            autoCorrect={false}
          />
          <View style={styles.modalButtons}>
            <TouchableOpacity style={styles.modalResetBtn} onPress={handleResetApiUrl}>
              <Text style={styles.modalResetBtnText}>Reset Default</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.modalSaveBtn} onPress={handleSaveApiUrl}>
              <Text style={styles.modalSaveBtnText}>Save</Text>
            </TouchableOpacity>
          </View>
          <TouchableOpacity style={styles.modalCloseBtn} onPress={() => setSettingsModalVisible(false)}>
            <Text style={styles.modalCloseText}>Cancel</Text>
          </TouchableOpacity>
        </View>
      </View>
    </Modal>
  );

  const handleAddSkill = async () => {
    if (!newSkillText.trim()) return;
    setAddingSkill(true);
    const res = await addSkill(newSkillText.trim());
    setAddingSkill(false);
    if (res.success) {
      setNewSkillText('');
      setSkillModalVisible(false);
    } else {
      Alert.alert('Error', res.message || 'Failed to add skill');
    }
  };

  const handleRemoveSkill = (skill: string) => {
    Alert.alert('Remove Skill', `Remove "${skill}" from your profile?`, [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Remove',
        style: 'destructive',
        onPress: async () => {
          await removeSkill(skill);
        },
      },
    ]);
  };

  const handleChangePassword = async () => {
    if (!currentPass || !newPass || !confirmPass) {
      Alert.alert('Required', 'Please fill in all password fields.');
      return;
    }
    if (newPass !== confirmPass) {
      Alert.alert('Mismatch', 'New passwords do not match.');
      return;
    }
    if (newPass.length < 8) {
      Alert.alert('Weak Password', 'Password must be at least 8 characters long.');
      return;
    }

    setChangingPass(true);
    const res = await changePassword(currentPass, newPass, confirmPass);
    setChangingPass(false);

    if (res.success) {
      Alert.alert('Success', 'Password changed successfully!');
      setPasswordModalVisible(false);
      setCurrentPass('');
      setNewPass('');
      setConfirmPass('');
    } else {
      Alert.alert('Error', res.message || 'Failed to change password.');
    }
  };

  const handleLogout = () => {
    Alert.alert('Sign Out', 'Are you sure you want to sign out?', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Sign Out',
        style: 'destructive',
        onPress: async () => {
          await logout();
          router.replace('/(tabs)');
        },
      },
    ]);
  };

  if (!isAuthenticated || !user) {
    return (
      <View style={styles.container}>
        <View style={styles.guestCard}>
          <View style={styles.guestAvatar}>
            <Ionicons name="person-circle-outline" size={72} color={COLORS.primary} />
          </View>
          <Text style={styles.guestTitle}>DMDP Jobseeker Portal</Text>
          <Text style={styles.guestSubtitle}>
            Connect with verified employers, earn DMDP certificates, and track hiring placement across Cebu City.
          </Text>

          <TouchableOpacity style={styles.primaryBtn} onPress={() => router.push('/auth/login')}>
            <Text style={styles.primaryBtnText}>Sign In to Account</Text>
          </TouchableOpacity>

          <TouchableOpacity style={styles.secondaryBtn} onPress={() => router.push('/auth/register')}>
            <Text style={styles.secondaryBtnText}>Create New Jobseeker Profile</Text>
          </TouchableOpacity>

          <TouchableOpacity style={styles.settingsLink} onPress={openSettings}>
            <Ionicons name="construct-outline" size={16} color={COLORS.textSecondary} />
            <Text style={styles.settingsLinkText}>Configure Backend IP ({getCurrentApiUrlSync()})</Text>
          </TouchableOpacity>
        </View>

        {/* API Settings Modal */}
        {renderSettingsModal()}
      </View>
    );
  }

  const skillsList = Array.isArray(user.skills) ? user.skills : [];
  const strength = user.profile_strength ?? user.profileStrength ?? 50;
  const address = user.address || {};
  const education = user.education_details || {};
  const workExp = user.work_experience || {};
  const eligibility = user.eligibility || {};
  const preferences = user.preferences || {};
  const social = user.social_status || {};

  const isVerified = Boolean(user.is_verified || user.isVerified);
  const isApproved = Boolean(user.isApproved || user.is_approved);
  const missingRequirements = user.missing_requirements || [];

  return (
    <ScrollView
      style={styles.container}
      showsVerticalScrollIndicator={false}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} colors={[COLORS.primary]} />}>
      {/* Cebu DMDP Jobseeker Digital ID Card */}
      <View style={styles.idCard}>
        <View style={styles.idCardAccentBar} />
        <View style={styles.idCardGlow} pointerEvents="none" />

        <View style={styles.idCardHeader}>
          <View style={styles.idBrandRow}>
            <View style={styles.idBrandEmblem}>
              <Ionicons name="shield-checkmark" size={14} color={COLORS.emerald400} />
            </View>
            <View>
              <Text style={styles.idCardDMDP}>TRABAGO • REGION VII</Text>
              <Text style={styles.idCardCategory}>DMDP Jobseeker Digital ID</Text>
            </View>
          </View>
          <View style={[styles.idCardBadge, !isVerified && styles.idCardBadgeIncomplete]}>
            <View style={[styles.idStatusDot, !isVerified && styles.idStatusDotIncomplete]} />
            <Text style={styles.idCardBadgeText}>{isVerified ? 'Verified' : (isApproved ? 'Incomplete' : 'Pending')}</Text>
          </View>
        </View>

        <View style={styles.idCardBody}>
          <TouchableOpacity
            style={styles.idAvatarBtn}
            activeOpacity={0.85}
            onPress={handlePickProfilePhoto}
            disabled={uploadingPhoto}>
            <View style={styles.idAvatar}>
              {uploadingPhoto ? (
                <ActivityIndicator size="small" color={COLORS.white} />
              ) : user.profile_photo_url || user.avatar ? (
                <Image
                  source={{ uri: (user.profile_photo_url || user.avatar) as string }}
                  style={styles.idAvatarImg}
                />
              ) : (
                <Text style={styles.idAvatarText}>
                  {(user.firstName || user.fullName || 'J').charAt(0).toUpperCase()}
                </Text>
              )}
            </View>
            <View style={styles.idAvatarCameraBadge}>
              <Ionicons name="camera" size={11} color={COLORS.navy} />
            </View>
          </TouchableOpacity>

          <View style={styles.idInfo}>
            <Text style={styles.idName} numberOfLines={1}>
              {user.fullName || `${user.firstName || ''} ${user.lastName || ''}`.trim() || 'Jobseeker'}
            </Text>
            <Text style={styles.idRole} numberOfLines={1}>
              {user.is_employed ? `Employed at ${user.hired_company || 'Employer'}` : (user.employmentStatus || 'Active Jobseeker')}
            </Text>
            <View style={styles.idNumberPill}>
              <Text style={styles.idNumber}>CEB-DMDP-{String(user.id || user.user_id).padStart(5, '0')}</Text>
            </View>
          </View>
        </View>

        <View style={styles.idCardFooter}>
          <View style={styles.idFooterCol}>
            <Text style={styles.idFooterLabel}>CITY / REGION</Text>
            <Text style={styles.idFooterValue} numberOfLines={1}>{address.city || 'Cebu City'}</Text>
          </View>
          <View style={styles.idFooterDivider} />
          <View style={styles.idFooterCol}>
            <Text style={styles.idFooterLabel}>CITIZENSHIP</Text>
            <Text style={styles.idFooterValue} numberOfLines={1}>{user.citizenship || 'Filipino'}</Text>
          </View>
          <View style={styles.idFooterDivider} />
          <View style={styles.idFooterCol}>
            <Text style={styles.idFooterLabel}>CIVIL STATUS</Text>
            <Text style={styles.idFooterValue} numberOfLines={1}>{user.civilStatus || 'Single'}</Text>
          </View>
        </View>
      </View>

      {/* Quick Action Shortcuts */}
      <View style={styles.quickActionRow}>
        <TouchableOpacity
          style={styles.quickActionCard}
          activeOpacity={0.85}
          onPress={() => router.push('/profile/edit')}>
          <View style={[styles.quickActionIcon, { backgroundColor: COLORS.purpleBg }]}>
            <Ionicons name="create-outline" size={20} color={COLORS.purple} />
          </View>
          <Text style={styles.quickActionLabel}>Edit Profile</Text>
        </TouchableOpacity>

        <TouchableOpacity
          style={styles.quickActionCard}
          activeOpacity={0.85}
          onPress={() => router.push('/profile/vault')}>
          <View style={[styles.quickActionIcon, { backgroundColor: COLORS.infoBg }]}>
            <Ionicons name="folder-open-outline" size={20} color={COLORS.info} />
          </View>
          <Text style={styles.quickActionLabel}>Documents</Text>
        </TouchableOpacity>

        <TouchableOpacity
          style={styles.quickActionCard}
          activeOpacity={0.85}
          onPress={() => setSkillModalVisible(true)}>
          <View style={[styles.quickActionIcon, { backgroundColor: COLORS.emerald50 }]}>
            <Ionicons name="add-circle-outline" size={20} color={COLORS.primary} />
          </View>
          <Text style={styles.quickActionLabel}>Add Skill</Text>
        </TouchableOpacity>
      </View>

      {/* Verification Notice Card if Incomplete / Unverified */}
      {!isVerified && (
        <View style={styles.verificationNoticeCard}>
          <View style={styles.verificationNoticeHeader}>
            <Ionicons name="alert-circle" size={20} color="#b45309" />
            <Text style={styles.verificationNoticeTitle}>
              {!isApproved ? "Account Pending Approval" : "Profile & Documents Incomplete"}
            </Text>
          </View>
          <Text style={styles.verificationNoticeDesc}>
            {!isApproved
              ? "Your registration is currently under review by DMDP officers. You will be able to apply for jobs once approved."
              : "Jobseekers cannot be tagged as Verified and cannot apply for job openings until profile details and required documents (Resume & Valid ID) are completed."}
          </Text>
          {missingRequirements.length > 0 && (
            <View style={styles.missingListContainer}>
              <Text style={styles.missingListLabel}>Missing Requirements:</Text>
              {missingRequirements.map((item, idx) => (
                <Text key={idx} style={styles.missingListItem}>• {item}</Text>
              ))}
            </View>
          )}
          <View style={styles.verificationActionsRow}>
            <TouchableOpacity style={styles.verificationBtnOutline} onPress={() => router.push('/profile/edit')}>
              <Text style={styles.verificationBtnOutlineText}>Complete Profile</Text>
            </TouchableOpacity>
            <TouchableOpacity style={styles.verificationBtnPrimary} onPress={() => router.push('/profile/vault')}>
              <Text style={styles.verificationBtnPrimaryText}>Document Vault</Text>
            </TouchableOpacity>
          </View>
        </View>
      )}

      {/* Profile Strength Progress Meter */}
      <View style={styles.section}>
        <View style={styles.strengthHeader}>
          <View>
            <Text style={styles.strengthLabel}>PROFILE COMPLETION METER</Text>
            <Text style={styles.strengthTitle}>{strength}% Comprehensive Score</Text>
          </View>
          <Ionicons name="speedometer-outline" size={24} color={COLORS.primary} />
        </View>
        <View style={styles.strengthBarBg}>
          <View style={[styles.strengthBarFill, { width: `${strength}%` }]} />
        </View>
      </View>

      {/* Social Welfare Classifications */}
      {(social.is_pwd || social.is_4ps || social.is_ofw || social.is_lgbtq || social.is_senior_citizen || social.is_immigrant) && (
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Social Welfare Classifications</Text>
          <View style={styles.socialRow}>
            {social.is_pwd && (
              <View style={[styles.socialBadge, { backgroundColor: COLORS.purpleBg }]}>
                <Ionicons name="accessibility" size={14} color={COLORS.purple} />
                <Text style={[styles.socialBadgeText, { color: COLORS.purple }]}>
                  PWD Registered {social.pwd_type ? `(${social.pwd_type})` : ''}
                </Text>
              </View>
            )}
            {social.is_4ps && (
              <View style={[styles.socialBadge, { backgroundColor: COLORS.infoBg }]}>
                <Ionicons name="people" size={14} color={COLORS.info} />
                <Text style={[styles.socialBadgeText, { color: COLORS.info }]}>4Ps Beneficiary</Text>
              </View>
            )}
            {social.is_ofw && (
              <View style={[styles.socialBadge, { backgroundColor: COLORS.warningBg }]}>
                <Ionicons name="airplane" size={14} color={COLORS.warning} />
                <Text style={[styles.socialBadgeText, { color: COLORS.warning }]}>OFW Returnee</Text>
              </View>
            )}
            {social.is_lgbtq && (
              <View style={[styles.socialBadge, { backgroundColor: COLORS.purpleBg }]}>
                <Ionicons name="heart" size={14} color={COLORS.purple} />
                <Text style={[styles.socialBadgeText, { color: COLORS.purple }]}>LGBTQ+ Community Member</Text>
              </View>
            )}
            {social.is_senior_citizen && (
              <View style={[styles.socialBadge, { backgroundColor: COLORS.infoBg }]}>
                <Ionicons name="people" size={14} color={COLORS.info} />
                <Text style={[styles.socialBadgeText, { color: COLORS.info }]}>Senior Citizen</Text>
              </View>
            )}
            {social.is_immigrant && (
              <View style={[styles.socialBadge, { backgroundColor: COLORS.warningBg }]}>
                <Ionicons name="globe-outline" size={14} color={COLORS.warning} />
                <Text style={[styles.socialBadgeText, { color: COLORS.warning }]}>
                  Immigrant / Migrant Worker{social.immigrant_origin ? ` (${social.immigrant_origin})` : ''}
                </Text>
              </View>
            )}
          </View>
        </View>
      )}

      {/* Personal & Contact Details */}
      <View style={styles.section}>
        <View style={styles.sectionHeaderRow}>
          <Text style={styles.sectionTitle}>Personal & Contact Details</Text>
        </View>
        <View style={styles.detailRow}>
          <Ionicons name="mail-outline" size={16} color={COLORS.primary} />
          <View style={styles.detailContent}>
            <Text style={styles.detailLabel}>Email</Text>
            <Text style={styles.detailValue}>{user.email}</Text>
          </View>
        </View>
        <View style={styles.detailRow}>
          <Ionicons name="call-outline" size={16} color={COLORS.primary} />
          <View style={styles.detailContent}>
            <Text style={styles.detailLabel}>Mobile</Text>
            <Text style={styles.detailValue}>{user.phone || user.mobile_number || 'Not provided'}</Text>
          </View>
        </View>
        <View style={styles.detailRow}>
          <Ionicons name="calendar-outline" size={16} color={COLORS.primary} />
          <View style={styles.detailContent}>
            <Text style={styles.detailLabel}>Birth Date & Gender</Text>
            <Text style={styles.detailValue}>
              {user.birthDate || 'Not specified'} • {user.sex || 'Male'}
            </Text>
          </View>
        </View>
        <View style={styles.detailRow}>
          <Ionicons name="home-outline" size={16} color={COLORS.primary} />
          <View style={styles.detailContent}>
            <Text style={styles.detailLabel}>Residential Address</Text>
            <Text style={styles.detailValue}>
              {address.full ||
                [address.street, address.barangay, address.city || 'Cebu City', address.province || 'Cebu']
                  .filter((part) => Boolean(part && String(part).trim()))
                  .join(', ') ||
                'Cebu City, Philippines'}
            </Text>
          </View>
        </View>
      </View>

      {/* Education & Experience */}
      <View style={styles.section}>
        <Text style={styles.sectionTitle}>Education & Work Background</Text>
        <View style={styles.detailRow}>
          <Ionicons name="school-outline" size={16} color={COLORS.primary} />
          <View style={styles.detailContent}>
            <Text style={styles.detailLabel}>Highest Education</Text>
            <Text style={styles.detailValue}>{education.level || user.education || 'College / Vocational Graduate'}</Text>
            {education.course && (
              <Text style={styles.detailSub}>{education.course} • {education.school} ({education.year_graduated || 'Graduated'})</Text>
            )}
          </View>
        </View>
        <View style={styles.detailRow}>
          <Ionicons name="briefcase-outline" size={16} color={COLORS.primary} />
          <View style={styles.detailContent}>
            <Text style={styles.detailLabel}>Work Experience</Text>
            <Text style={styles.detailValue}>{workExp.position || 'Registered Jobseeker'}</Text>
            {workExp.company && (
              <Text style={styles.detailSub}>{workExp.company} ({workExp.duration || 'Previous'})</Text>
            )}
          </View>
        </View>
        {(eligibility.civil_service || eligibility.prc_license || eligibility.tesda_nc || eligibility.driver_license) && (
          <View style={styles.detailRow}>
            <Ionicons name="ribbon-outline" size={16} color={COLORS.primary} />
            <View style={styles.detailContent}>
              <Text style={styles.detailLabel}>Professional Licenses & Eligibility</Text>
              <Text style={styles.detailValue}>
                {[
                  eligibility.civil_service ? `Civil Service (${eligibility.civil_service})` : null,
                  eligibility.prc_license ? `PRC License (${eligibility.prc_license})` : null,
                  eligibility.tesda_nc ? `TESDA NC (${eligibility.tesda_nc})` : null,
                  eligibility.driver_license ? `Driver's License (${eligibility.driver_license})` : null,
                ].filter(Boolean).join(' • ')}
              </Text>
            </View>
          </View>
        )}
      </View>

      {/* Career Preferences */}
      {(preferences.occupation1 || preferences.industry1 || preferences.salary_expectation) && (
        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Career & Job Preferences</Text>
          <View style={styles.detailRow}>
            <Ionicons name="star-outline" size={16} color={COLORS.primary} />
            <View style={styles.detailContent}>
              <Text style={styles.detailLabel}>Desired Roles</Text>
              <Text style={styles.detailValue}>
                {[preferences.occupation1, preferences.occupation2, preferences.occupation3].filter(Boolean).join(', ') || 'Any matched role'}
              </Text>
            </View>
          </View>
          {(preferences.industry1 || preferences.industry2 || preferences.industry3) && (
            <View style={styles.detailRow}>
              <Ionicons name="business-outline" size={16} color={COLORS.primary} />
              <View style={styles.detailContent}>
                <Text style={styles.detailLabel}>Preferred Industry</Text>
                <Text style={styles.detailValue}>
                  {[preferences.industry1, preferences.industry2, preferences.industry3].filter(Boolean).join(', ')}
                </Text>
              </View>
            </View>
          )}
          {preferences.salary_expectation && (
            <View style={styles.detailRow}>
              <Ionicons name="cash-outline" size={16} color={COLORS.primary} />
              <View style={styles.detailContent}>
                <Text style={styles.detailLabel}>Expected Compensation</Text>
                <Text style={styles.detailValue}>{preferences.salary_expectation}</Text>
              </View>
            </View>
          )}
        </View>
      )}

      {/* Skills Matrix */}
      <View style={styles.section}>
        <View style={styles.sectionHeaderRow}>
          <Text style={styles.sectionTitle}>Skills Matrix ({skillsList.length})</Text>
          <TouchableOpacity onPress={() => setSkillModalVisible(true)}>
            <Text style={styles.sectionLink}>+ Add Skill</Text>
          </TouchableOpacity>
        </View>
        {skillsList.length > 0 ? (
          <View style={styles.chipsContainer}>
            {skillsList.map((skill: string, index: number) => (
              <TouchableOpacity
                key={index}
                style={styles.chip}
                onLongPress={() => handleRemoveSkill(skill)}>
                <Ionicons name="checkmark-circle" size={13} color={COLORS.primary} style={{ marginRight: 4 }} />
                <Text style={styles.chipText}>{skill}</Text>
                <TouchableOpacity onPress={() => handleRemoveSkill(skill)} style={{ marginLeft: 4 }}>
                  <Ionicons name="close-circle" size={14} color={COLORS.textMuted} />
                </TouchableOpacity>
              </TouchableOpacity>
            ))}
          </View>
        ) : (
          <Text style={styles.emptySkillsText}>
            No skills added yet. Tap "+ Add Skill" or "Edit Profile" to list your competencies.
          </Text>
        )}
      </View>

      {/* Jobseeker Services & Actions */}
      <View style={styles.section}>
        <Text style={styles.sectionTitle}>Jobseeker Services</Text>

        <TouchableOpacity
          style={styles.menuItem}
          onPress={() => router.push('/profile/vault')}>
          <View style={[styles.menuIcon, { backgroundColor: COLORS.infoBg }]}>
            <Ionicons name="folder-open-outline" size={20} color={COLORS.info} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.menuTitle}>Document Hub & Verification Vault</Text>
            <Text style={styles.menuSubtitle}>Manage Resumes, Valid IDs, and DMDP Certificates</Text>
          </View>
          <Ionicons name="chevron-forward" size={18} color={COLORS.textMuted} />
        </TouchableOpacity>

        <TouchableOpacity
          style={styles.menuItem}
          onPress={() => router.push('/profile/edit')}>
          <View style={[styles.menuIcon, { backgroundColor: COLORS.purpleBg }]}>
            <Ionicons name="create-outline" size={20} color={COLORS.purple} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.menuTitle}>Comprehensive Profile Editor</Text>
            <Text style={styles.menuSubtitle}>Edit all 8 personal, education, and career sections</Text>
          </View>
          <Ionicons name="chevron-forward" size={18} color={COLORS.textMuted} />
        </TouchableOpacity>

        <TouchableOpacity
          style={styles.menuItem}
          onPress={() => setPasswordModalVisible(true)}>
          <View style={[styles.menuIcon, { backgroundColor: COLORS.warningBg }]}>
            <Ionicons name="key-outline" size={20} color={COLORS.warning} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.menuTitle}>Account Security</Text>
            <Text style={styles.menuSubtitle}>Change your account login password</Text>
          </View>
          <Ionicons name="chevron-forward" size={18} color={COLORS.textMuted} />
        </TouchableOpacity>

        <TouchableOpacity style={styles.menuItem} onPress={openSettings}>
          <View style={[styles.menuIcon, { backgroundColor: COLORS.surfaceSubtle }]}>
            <Ionicons name="construct-outline" size={20} color={COLORS.textSecondary} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.menuTitle}>Backend Connection IP</Text>
            <Text style={styles.menuSubtitle}>{getCurrentApiUrlSync()}</Text>
          </View>
          <Ionicons name="chevron-forward" size={18} color={COLORS.textMuted} />
        </TouchableOpacity>
      </View>

      {/* Sign Out Button */}
      <View style={styles.logoutContainer}>
        <TouchableOpacity style={styles.logoutBtn} onPress={handleLogout}>
          <Ionicons name="log-out-outline" size={18} color={COLORS.danger} />
          <Text style={styles.logoutBtnText}>Sign Out from TrabaGo</Text>
        </TouchableOpacity>
      </View>

      <View style={{ height: 40 }} />

      {/* Add Skill Modal */}
      <Modal visible={skillModalVisible} transparent animationType="fade">
        <View style={styles.modalOverlay}>
          <View style={styles.modalContent}>
            <Text style={styles.modalTitle}>Add Skill to Profile</Text>
            <Text style={styles.modalSubtitle}>Enter a technical or vocational competence:</Text>
            <TextInput
              style={styles.input}
              placeholder="e.g. Graphic Design, Auto Mechanics, Accounting"
              placeholderTextColor={COLORS.slate400}
              value={newSkillText}
              onChangeText={setNewSkillText}
            />
            <View style={styles.modalButtons}>
              <TouchableOpacity
                style={styles.modalCancelBtn}
                onPress={() => setSkillModalVisible(false)}>
                <Text style={styles.modalCancelText}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={styles.modalSaveBtn}
                onPress={handleAddSkill}
                disabled={addingSkill}>
                {addingSkill ? (
                  <ActivityIndicator color={COLORS.white} />
                ) : (
                  <Text style={styles.modalSaveBtnText}>Add Skill</Text>
                )}
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      {/* Change Password Modal */}
      <Modal
        visible={passwordModalVisible}
        transparent
        animationType="fade"
        onRequestClose={() => setPasswordModalVisible(false)}>
        <View style={styles.modalOverlay}>
          <View style={styles.modalContent}>
            <Text style={styles.modalTitle}>Change Account Password</Text>
            <Text style={styles.modalSubtitle}>Update your TrabaGo login credentials:</Text>

            <Text style={styles.modalFieldLabel}>Current Password *</Text>
            <TextInput
              style={styles.input}
              placeholder="••••••••"
              placeholderTextColor={COLORS.slate400}
              value={currentPass}
              onChangeText={setCurrentPass}
              secureTextEntry={!showPasswords}
            />

            <Text style={styles.modalFieldLabel}>New Password (Min 8 chars) *</Text>
            <TextInput
              style={styles.input}
              placeholder="••••••••"
              placeholderTextColor={COLORS.slate400}
              value={newPass}
              onChangeText={setNewPass}
              secureTextEntry={!showPasswords}
            />

            <Text style={styles.modalFieldLabel}>Confirm New Password *</Text>
            <TextInput
              style={styles.input}
              placeholder="••••••••"
              placeholderTextColor={COLORS.slate400}
              value={confirmPass}
              onChangeText={setConfirmPass}
              secureTextEntry={!showPasswords}
            />

            <TouchableOpacity
              style={styles.showPassToggle}
              onPress={() => setShowPasswords((prev) => !prev)}>
              <Ionicons
                name={showPasswords ? 'eye-off-outline' : 'eye-outline'}
                size={16}
                color={COLORS.primary}
              />
              <Text style={styles.showPassToggleText}>
                {showPasswords ? 'Hide passwords' : 'Show passwords'}
              </Text>
            </TouchableOpacity>

            <View style={styles.modalButtons}>
              <TouchableOpacity
                style={styles.modalCancelBtn}
                onPress={() => setPasswordModalVisible(false)}>
                <Text style={styles.modalCancelText}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity
                style={styles.modalSaveBtn}
                onPress={handleChangePassword}
                disabled={changingPass}>
                {changingPass ? (
                  <ActivityIndicator color={COLORS.white} />
                ) : (
                  <Text style={styles.modalSaveBtnText}>Update Password</Text>
                )}
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>
      {/* API Settings Modal */}
      {renderSettingsModal()}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: COLORS.background,
  },
  guestCard: {
    margin: SPACING.lg,
    backgroundColor: COLORS.white,
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.xl,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: COLORS.border,
  },
  guestAvatar: {
    marginBottom: SPACING.md,
  },
  guestTitle: {
    fontSize: 21,
    fontWeight: '700',
    color: COLORS.navy,
    textAlign: 'center',
    letterSpacing: -0.4,
  },
  guestSubtitle: {
    fontSize: 13,
    color: COLORS.textMuted,
    textAlign: 'center',
    marginTop: SPACING.sm,
    lineHeight: 19,
    marginBottom: SPACING.xl,
  },
  primaryBtn: {
    backgroundColor: COLORS.navy,
    width: '100%',
    paddingVertical: 14,
    borderRadius: BORDER_RADIUS.lg,
    alignItems: 'center',
    marginBottom: SPACING.sm,
  },
  primaryBtnText: {
    color: COLORS.white,
    fontSize: 14,
    fontWeight: '600',
  },
  secondaryBtn: {
    backgroundColor: COLORS.surfaceSubtle,
    width: '100%',
    paddingVertical: 14,
    borderRadius: BORDER_RADIUS.lg,
    alignItems: 'center',
    marginBottom: SPACING.lg,
  },
  secondaryBtnText: {
    color: COLORS.navy,
    fontSize: 14,
    fontWeight: '600',
  },
  settingsLink: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingTop: SPACING.sm,
  },
  settingsLinkText: {
    fontSize: 12,
    color: COLORS.textMuted,
  },
  idCard: {
    backgroundColor: '#0F172A',
    margin: SPACING.lg,
    borderRadius: 20,
    padding: SPACING.xl,
    paddingTop: SPACING.lg + 2,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.08)',
    overflow: 'hidden',
    position: 'relative',
  },
  idCardAccentBar: {
    position: 'absolute',
    top: 0,
    left: 0,
    right: 0,
    height: 3,
    backgroundColor: COLORS.primaryLight,
  },
  idCardGlow: {
    position: 'absolute',
    top: -48,
    right: -36,
    width: 140,
    height: 140,
    borderRadius: 70,
    backgroundColor: 'rgba(16, 185, 129, 0.12)',
  },
  idCardHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingBottom: SPACING.md,
    borderBottomWidth: 1,
    borderBottomColor: 'rgba(255,255,255,0.08)',
  },
  idBrandRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
  },
  idBrandEmblem: {
    width: 30,
    height: 30,
    borderRadius: 9,
    backgroundColor: 'rgba(16, 185, 129, 0.14)',
    borderWidth: 1,
    borderColor: 'rgba(16, 185, 129, 0.25)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  idCardDMDP: {
    color: COLORS.emerald400,
    fontSize: 9.5,
    fontWeight: '700',
    letterSpacing: 1,
  },
  idCardCategory: {
    color: COLORS.white,
    fontSize: 12.5,
    fontWeight: '600',
    marginTop: 1,
    letterSpacing: -0.1,
  },
  idCardBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: 'rgba(16,185,129,0.16)',
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: BORDER_RADIUS.full,
    gap: 5,
    borderWidth: 1,
    borderColor: 'rgba(16,185,129,0.28)',
  },
  idStatusDot: {
    width: 6,
    height: 6,
    borderRadius: 3,
    backgroundColor: COLORS.emerald400,
  },
  idStatusDotIncomplete: {
    backgroundColor: COLORS.warning,
  },
  idCardBadgeText: {
    color: COLORS.white,
    fontSize: 10.5,
    fontWeight: '600',
  },
  idCardBadgeIncomplete: {
    backgroundColor: 'rgba(245,158,11,0.16)',
    borderColor: 'rgba(245,158,11,0.3)',
  },
  verificationNoticeCard: {
    marginHorizontal: SPACING.lg,
    marginBottom: SPACING.md,
    backgroundColor: COLORS.warningBg,
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.lg,
    borderWidth: 1,
    borderColor: COLORS.warningBorder,
  },
  verificationNoticeHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginBottom: 4,
  },
  verificationNoticeTitle: {
    fontSize: 14,
    fontWeight: '700',
    color: '#92400e',
  },
  verificationNoticeDesc: {
    fontSize: 12,
    color: '#b45309',
    lineHeight: 18,
  },
  missingListContainer: {
    marginTop: SPACING.sm,
    padding: SPACING.sm,
    backgroundColor: 'rgba(255,255,255,0.8)',
    borderRadius: BORDER_RADIUS.md,
    borderWidth: 1,
    borderColor: '#fde68a',
  },
  missingListLabel: {
    fontSize: 11,
    fontWeight: '700',
    color: '#78350f',
    marginBottom: 2,
  },
  missingListItem: {
    fontSize: 11,
    color: '#92400e',
    marginLeft: 4,
    fontWeight: '500',
  },
  verificationActionsRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: SPACING.sm,
    marginTop: SPACING.md,
  },
  verificationBtnOutline: {
    flex: 1,
    paddingVertical: 9,
    borderRadius: BORDER_RADIUS.lg,
    borderWidth: 1,
    borderColor: '#d97706',
    alignItems: 'center',
    backgroundColor: COLORS.white,
  },
  verificationBtnOutlineText: {
    fontSize: 12,
    fontWeight: '700',
    color: '#b45309',
  },
  verificationBtnPrimary: {
    flex: 1,
    paddingVertical: 9,
    borderRadius: BORDER_RADIUS.lg,
    backgroundColor: COLORS.navy,
    alignItems: 'center',
  },
  verificationBtnPrimaryText: {
    fontSize: 12,
    fontWeight: '700',
    color: COLORS.white,
  },
  idCardBody: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: SPACING.lg,
    marginBottom: SPACING.lg,
  },
  idAvatarBtn: {
    position: 'relative',
    marginRight: SPACING.md,
  },
  idAvatar: {
    width: 64,
    height: 64,
    borderRadius: 16,
    backgroundColor: 'rgba(255,255,255,0.1)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.16)',
    justifyContent: 'center',
    alignItems: 'center',
    overflow: 'hidden',
  },
  idAvatarImg: {
    width: '100%',
    height: '100%',
    resizeMode: 'cover',
  },
  idAvatarCameraBadge: {
    position: 'absolute',
    right: -4,
    bottom: -4,
    width: 24,
    height: 24,
    borderRadius: 12,
    backgroundColor: COLORS.white,
    justifyContent: 'center',
    alignItems: 'center',
    borderWidth: 2,
    borderColor: '#0F172A',
  },
  idAvatarText: {
    color: COLORS.white,
    fontSize: 22,
    fontWeight: '700',
  },
  idInfo: {
    flex: 1,
  },
  idName: {
    color: COLORS.white,
    fontSize: 19,
    fontWeight: '700',
    letterSpacing: -0.4,
  },
  idRole: {
    color: COLORS.slate300,
    fontSize: 12.5,
    marginTop: 2,
    fontWeight: '400',
  },
  idNumberPill: {
    alignSelf: 'flex-start',
    marginTop: 8,
    backgroundColor: 'rgba(255,255,255,0.07)',
    paddingHorizontal: 9,
    paddingVertical: 3,
    borderRadius: 6,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.08)',
  },
  idNumber: {
    color: COLORS.slate200,
    fontSize: 11,
    fontFamily: Platform.OS === 'ios' ? 'Courier' : 'monospace',
    fontWeight: '600',
    letterSpacing: 0.6,
  },
  idCardFooter: {
    borderTopWidth: 1,
    borderTopColor: 'rgba(255,255,255,0.08)',
    paddingTop: SPACING.md,
    flexDirection: 'row',
    alignItems: 'center',
  },
  idFooterCol: {
    flex: 1,
  },
  idFooterDivider: {
    width: 1,
    height: 24,
    backgroundColor: 'rgba(255,255,255,0.08)',
    marginHorizontal: SPACING.sm,
  },
  idFooterLabel: {
    color: COLORS.slate400,
    fontSize: 9,
    fontWeight: '600',
    letterSpacing: 0.8,
  },
  idFooterValue: {
    color: COLORS.white,
    fontSize: 12,
    fontWeight: '600',
    marginTop: 2,
  },
  strengthHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: SPACING.sm,
  },
  strengthLabel: {
    fontSize: 11,
    fontWeight: '600',
    color: COLORS.primary,
    letterSpacing: 0.4,
  },
  strengthTitle: {
    fontSize: 14,
    fontWeight: '700',
    color: COLORS.navy,
    marginTop: 2,
  },
  strengthBarBg: {
    height: 6,
    backgroundColor: COLORS.surfaceSubtle,
    borderRadius: 3,
    overflow: 'hidden',
  },
  strengthBarFill: {
    height: '100%',
    backgroundColor: COLORS.primary,
    borderRadius: 3,
  },
  socialRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: SPACING.xs,
    marginTop: SPACING.xs,
  },
  socialBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: SPACING.md,
    paddingVertical: 6,
    borderRadius: BORDER_RADIUS.full,
  },
  socialBadgeText: {
    fontSize: 12,
    fontWeight: '600',
  },
  section: {
    backgroundColor: COLORS.white,
    marginHorizontal: SPACING.lg,
    marginBottom: SPACING.md,
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.lg,
    borderWidth: 1,
    borderColor: COLORS.border,
  },
  sectionHeaderRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: SPACING.md,
  },
  sectionTitle: {
    fontSize: 15,
    fontWeight: '700',
    color: COLORS.navy,
    marginBottom: SPACING.sm,
    letterSpacing: -0.2,
  },
  sectionLink: {
    fontSize: 12,
    fontWeight: '600',
    color: COLORS.primary,
  },
  detailRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    paddingVertical: SPACING.xs,
    gap: SPACING.md,
  },
  detailContent: {
    flex: 1,
  },
  detailLabel: {
    fontSize: 11,
    color: COLORS.textMuted,
    fontWeight: '500',
  },
  detailValue: {
    fontSize: 13,
    fontWeight: '600',
    color: COLORS.navy,
    marginTop: 1,
  },
  detailSub: {
    fontSize: 11,
    color: COLORS.textMuted,
    marginTop: 2,
  },
  chipsContainer: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 6,
    marginTop: SPACING.xs,
  },
  chip: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: COLORS.surfaceSubtle,
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: BORDER_RADIUS.full,
  },
  chipText: {
    fontSize: 12,
    fontWeight: '500',
    color: COLORS.navy,
  },
  emptySkillsText: {
    fontSize: 12,
    color: COLORS.textMuted,
    fontStyle: 'italic',
    marginTop: 4,
  },
  menuItem: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: SPACING.md,
    borderBottomWidth: 1,
    borderBottomColor: COLORS.borderLight,
  },
  menuIcon: {
    width: 36,
    height: 36,
    borderRadius: BORDER_RADIUS.lg,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: SPACING.md,
  },
  menuTitle: {
    fontSize: 14,
    fontWeight: '600',
    color: COLORS.navy,
  },
  menuSubtitle: {
    fontSize: 12,
    color: COLORS.textMuted,
    marginTop: 2,
  },
  logoutContainer: {
    marginHorizontal: SPACING.lg,
    marginTop: SPACING.sm,
  },
  logoutBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    backgroundColor: COLORS.white,
    paddingVertical: 14,
    borderRadius: BORDER_RADIUS.xl,
    borderWidth: 1,
    borderColor: COLORS.dangerBorder,
  },
  logoutBtnText: {
    color: COLORS.danger,
    fontSize: 14,
    fontWeight: '600',
  },
  modalOverlay: {
    flex: 1,
    backgroundColor: 'rgba(15, 23, 42, 0.5)',
    justifyContent: 'center',
    alignItems: 'center',
    padding: SPACING.xl,
  },
  modalContent: {
    backgroundColor: COLORS.white,
    width: '100%',
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.xl,
  },
  modalTitle: {
    fontSize: 17,
    fontWeight: '700',
    color: COLORS.navy,
    marginBottom: 4,
  },
  modalSubtitle: {
    fontSize: 12,
    color: COLORS.textMuted,
    marginBottom: SPACING.md,
    lineHeight: 17,
  },
  modalFieldLabel: {
    fontSize: 12,
    fontWeight: '600',
    color: COLORS.textSecondary,
    marginBottom: 6,
  },
  input: {
    backgroundColor: COLORS.surfaceSubtle,
    borderRadius: BORDER_RADIUS.lg,
    paddingHorizontal: SPACING.md,
    height: 48,
    fontSize: 14,
    color: COLORS.text,
    marginBottom: SPACING.md,
  },
  modalButtons: {
    flexDirection: 'row',
    justifyContent: 'flex-end',
    gap: SPACING.sm,
    marginTop: SPACING.sm,
  },
  modalCancelBtn: {
    paddingVertical: 10,
    paddingHorizontal: SPACING.lg,
    borderRadius: BORDER_RADIUS.md,
  },
  modalCancelText: {
    color: COLORS.slate500,
    fontSize: 13,
    fontWeight: '600',
  },
  modalResetBtn: {
    paddingVertical: 10,
    paddingHorizontal: SPACING.md,
    borderRadius: BORDER_RADIUS.md,
  },
  modalResetBtnText: {
    color: COLORS.danger,
    fontSize: 13,
    fontWeight: '600',
  },
  modalSaveBtn: {
    backgroundColor: COLORS.primary,
    paddingVertical: 10,
    paddingHorizontal: SPACING.xl,
    borderRadius: BORDER_RADIUS.xl,
    ...SHADOWS.sm,
  },
  modalSaveBtnText: {
    color: COLORS.white,
    fontSize: 13,
    fontWeight: '700',
  },
  modalCloseBtn: {
    alignItems: 'center',
    marginTop: SPACING.md,
  },
  modalCloseText: {
    color: COLORS.slate400,
    fontSize: 12,
    fontWeight: '500',
  },
  quickActionRow: {
    flexDirection: 'row',
    gap: SPACING.sm,
    marginHorizontal: SPACING.lg,
    marginBottom: SPACING.md,
  },
  quickActionCard: {
    flex: 1,
    backgroundColor: COLORS.white,
    borderRadius: BORDER_RADIUS.xl,
    paddingVertical: SPACING.md,
    paddingHorizontal: SPACING.sm,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: COLORS.border,
    ...SHADOWS.sm,
  },
  quickActionIcon: {
    width: 40,
    height: 40,
    borderRadius: BORDER_RADIUS.lg,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 6,
  },
  quickActionLabel: {
    fontSize: 12,
    fontWeight: '700',
    color: COLORS.navy,
  },
  showPassToggle: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    alignSelf: 'flex-start',
    marginTop: -4,
    marginBottom: SPACING.md,
  },
  showPassToggleText: {
    fontSize: 12,
    fontWeight: '600',
    color: COLORS.primary,
  },
});

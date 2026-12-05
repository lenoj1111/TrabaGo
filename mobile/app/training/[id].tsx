import React, { useState, useEffect, useCallback } from 'react';
import {
  View,
  Text,
  StyleSheet,
  ScrollView,
  TextInput,
  TouchableOpacity,
  ActivityIndicator,
  Alert,
  Linking,
  Image,
} from 'react-native';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import * as WebBrowser from 'expo-web-browser';

import { GradedQuizResponse, trainingService } from '../../src/services/trainingService';
import { TrainingProgramItem, QuizQuestion } from '../../src/types';
import { COLORS, SPACING, BORDER_RADIUS, SHADOWS } from '../../src/constants/theme';
import { useAuth } from '../../src/context/AuthContext';

interface QuizResultState {
  objectiveScore: {
    correct_count: number;
    question_count: number;
    earned_points: number;
    total_points: number;
    percentage: number | null;
  } | null;
  passed: boolean;
  reviewStatus: string;
  assessmentAttempts: number;
  certificateIssued: boolean;
  responses: GradedQuizResponse[];
}

export default function TrainingDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { isAuthenticated } = useAuth();

  const [training, setTraining] = useState<TrainingProgramItem | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [enrolling, setEnrolling] = useState<boolean>(false);

  // Quiz state
  const [quizMode, setQuizMode] = useState<boolean>(false);
  const [currentQuestionIndex, setCurrentQuestionIndex] = useState<number>(0);
  const [selectedAnswers, setSelectedAnswers] = useState<Record<string, string | number>>({});
  const [quizFinished, setQuizFinished] = useState<boolean>(false);
  const [quizResult, setQuizResult] = useState<QuizResultState | null>(null);
  const [submittingQuiz, setSubmittingQuiz] = useState<boolean>(false);
  const [showReview, setShowReview] = useState<boolean>(false);

  const loadTraining = useCallback(async () => {
    if (!id) {
      setLoading(false);
      return;
    }
    setLoading(true);
    try {
      const data = await trainingService.getTrainingById(id);
      setTraining(data);
    } catch (err) {
      console.warn('[ErrorHandling] Failed to fetch training details:', err);
      setTraining(null);
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    void loadTraining();
  }, [loadTraining]);

  const handleEnroll = async () => {
    if (!id) return;
    if (!isAuthenticated) {
      Alert.alert(
        'Sign In Required',
        'Please sign in with your Jobseeker account to enroll in this course and take the competency assessment.',
        [
          { text: 'Sign In', onPress: () => router.push('/auth/login') },
          { text: 'Cancel', style: 'cancel' },
        ]
      );
      return;
    }

    setEnrolling(true);
    try {
      const res = await trainingService.enroll(id);
      if (res.success) {
        Alert.alert('Enrolled Successfully', res.message || 'You are now enrolled in this course.');
        await loadTraining();
      } else {
        Alert.alert('Enrollment Notice', res.message || 'Unable to enroll in this course.');
      }
    } catch (err: any) {
      Alert.alert('Error', err.message || 'Failed to enroll in this course.');
    } finally {
      setEnrolling(false);
    }
  };

  // Consolidate questions from topics or directly from program
  const getQuestions = (): QuizQuestion[] => {
    return training?.questions ?? [];
  };

  const questions = getQuestions();

  const handleSelectOption = (questionId: number, optionIndex: number) => {
    setSelectedAnswers((prev) => ({
      ...prev,
      [questionId]: optionIndex,
    }));
  };

  const handleEssayChange = (questionId: number, response: string) => {
    setSelectedAnswers((prev) => ({
      ...prev,
      [questionId]: response,
    }));
  };

  const handleNext = () => {
    if (currentQuestionIndex < questions.length - 1) {
      setCurrentQuestionIndex((prev) => prev + 1);
    }
  };

  const handlePrev = () => {
    if (currentQuestionIndex > 0) {
      setCurrentQuestionIndex((prev) => prev - 1);
    }
  };

  const handleSubmitQuiz = async () => {
    if (!id) return;
    setSubmittingQuiz(true);
    try {
      const res = await trainingService.submitQuiz(id, {
        responses: selectedAnswers,
      });

      if (!res.success) {
        Alert.alert('Assessment Not Submitted', res.message || 'Please review your answers and try again.');
        return;
      }

      const nextReviewStatus = res.review_status || 'pending';
      const nextPassed = Boolean(res.passed);
      const nextCertificateIssued = Boolean(res.certificate_issued);

      setQuizResult({
        objectiveScore: res.objective_score ?? null,
        passed: nextPassed,
        reviewStatus: nextReviewStatus,
        assessmentAttempts: res.assessment_attempts ?? 1,
        certificateIssued: nextCertificateIssued,
        responses: res.responses ?? [],
      });
      setTraining((prev) =>
        prev
          ? {
              ...prev,
              review_status: nextReviewStatus,
              passed: nextPassed,
              certificate_issued: nextCertificateIssued,
            }
          : prev
      );
      setQuizFinished(true);
      setShowReview(true);
    } catch (err: any) {
      Alert.alert('Error', err.message || 'Failed to submit quiz.');
    } finally {
      setSubmittingQuiz(false);
    }
  };

  // Direct In-App Video Playback with fallbacks
  const handleWatchVideo = async (url: string) => {
    try {
      await WebBrowser.openBrowserAsync(url, {
        presentationStyle: WebBrowser.WebBrowserPresentationStyle.FULL_SCREEN,
        toolbarColor: COLORS.navy,
        controlsColor: COLORS.white,
      });
    } catch {
      try {
        await Linking.openURL(url);
      } catch (e: any) {
        Alert.alert('Unable to Play Video', e.message || 'Could not open video URL.');
      }
    }
  };

  if (loading) {
    return (
      <View style={styles.centerContainer}>
        <ActivityIndicator size="large" color={COLORS.primary} />
        <Text style={styles.loadingText}>Loading training module...</Text>
      </View>
    );
  }

  if (!training) {
    return (
      <View style={styles.centerContainer}>
        <View style={styles.emptyIconCircle}>
          <Ionicons name="alert-circle-outline" size={36} color={COLORS.danger} />
        </View>
        <Text style={styles.emptyTitle}>Course Not Found</Text>
        <TouchableOpacity style={styles.backBtn} onPress={() => router.back()}>
          <Text style={styles.backBtnText}>Back to Training</Text>
        </TouchableOpacity>
      </View>
    );
  }

  // If Quiz Completed View
  if (quizFinished && quizResult) {
    const passingThreshold = training.passing_score ?? 80;
    const percentage = quizResult.objectiveScore?.percentage;

    return (
      <ScrollView style={styles.container} contentContainerStyle={styles.scrollContent} showsVerticalScrollIndicator={false}>
        <View style={styles.resultCard}>
          <View
            style={[
              styles.resultIconBox,
              { backgroundColor: quizResult.passed ? COLORS.emerald50 : COLORS.dangerBg },
            ]}>
            <Ionicons
              name={quizResult.passed ? 'ribbon' : 'close-circle'}
              size={56}
              color={quizResult.passed ? COLORS.emerald600 : COLORS.danger}
            />
          </View>

          <Text style={styles.resultTitle}>
            {quizResult.reviewStatus === 'pending'
              ? 'Awaiting Trainer Review'
              : quizResult.passed
                ? 'Competency Assessment Passed!'
                : 'Assessment Not Passed'}
          </Text>

          <View style={styles.scoreBadge}>
            <Text style={styles.resultScore}>
              {percentage === null || percentage === undefined
                ? 'Objective score pending'
                : `Score: ${quizResult.objectiveScore?.correct_count}/${quizResult.objectiveScore?.question_count} (${percentage}%)`}
            </Text>
          </View>

          <Text style={styles.resultDesc}>
            {quizResult.reviewStatus === 'pending'
              ? 'Your essay response has been sent to the trainer for review. The final result will appear after the trainer reviews your assessment.'
              : quizResult.passed
                ? `You met the ${passingThreshold}% passing score. Return to the DMDP for your practical demo; your trainer issues the certificate after confirmation.`
                : `You did not meet the ${passingThreshold}% passing score. Review your responses and course materials, then retake the assessment.`}
          </Text>

          {quizResult.certificateIssued && (
            <View style={styles.certificateBanner}>
              <View style={styles.certBadgeHeader}>
                <Ionicons name="shield-checkmark" size={18} color={COLORS.emerald700} />
                <Text style={styles.certBadgeHeaderText}>OFFICIAL CERTIFICATE ISSUED</Text>
              </View>
              <Text style={styles.certBadgeCourse}>{training.title}</Text>
              <Text style={styles.certBadgeSub}>
                Added to your Profile Skills & Credentials Vault.
              </Text>

              <TouchableOpacity
                style={styles.viewVaultBtn}
                activeOpacity={0.85}
                onPress={() => router.push('/profile/vault')}>
                <Ionicons name="folder-open-outline" size={16} color={COLORS.white} />
                <Text style={styles.viewVaultBtnText}>View in Credentials Vault</Text>
              </TouchableOpacity>
            </View>
          )}

          {/* Action Buttons */}
          <View style={styles.resultActionRow}>
            <TouchableOpacity
              style={styles.toggleReviewBtn}
              activeOpacity={0.85}
              onPress={() => setShowReview(!showReview)}>
              <Ionicons
                name={showReview ? 'chevron-up-circle-outline' : 'help-circle-outline'}
                size={16}
                color={COLORS.navy}
              />
              <Text style={styles.toggleReviewBtnText}>
                {showReview ? 'Hide Answer Review' : 'Review Assessment Answers'}
              </Text>
            </TouchableOpacity>

            {quizResult.reviewStatus === 'needs_retake' && (
              <TouchableOpacity
                style={styles.retakeBtn}
                activeOpacity={0.85}
                onPress={() => {
                  setQuizMode(true);
                  setQuizFinished(false);
                  setSelectedAnswers({});
                  setCurrentQuestionIndex(0);
                  setShowReview(false);
                }}>
                <Ionicons name="refresh" size={16} color={COLORS.white} />
                <Text style={styles.retakeBtnText}>Retake Assessment</Text>
              </TouchableOpacity>
            )}

            <TouchableOpacity
              style={styles.doneBtn}
              activeOpacity={0.85}
              onPress={() => {
                setQuizMode(false);
                setQuizFinished(false);
                setSelectedAnswers({});
                setCurrentQuestionIndex(0);
                router.replace('/(tabs)/training');
              }}>
              <Text style={styles.doneBtnText}>Return to Training Hub</Text>
            </TouchableOpacity>
          </View>
        </View>

        {/* Detailed Answer Review Section */}
        {showReview && (
          <View style={styles.reviewSection}>
            <Text style={styles.reviewSectionTitle}>Question-by-Question Review</Text>
            <Text style={styles.reviewSectionSub}>
              Review your answers against official DOLE-DMDP criteria.
            </Text>

            {quizResult.responses.map((response, qIdx) => {
              const isCorrect = response.is_correct === true;
              const hasObjectiveResult = response.is_correct !== null;

              return (
                <View
                  key={response.assessment_id}
                  style={[
                    styles.reviewCard,
                    hasObjectiveResult && (isCorrect ? styles.reviewCardCorrect : styles.reviewCardIncorrect),
                  ]}>
                  <View style={styles.reviewCardHeader}>
                    <View style={[styles.qNumberPill, hasObjectiveResult && (isCorrect ? styles.qPillCorrect : styles.qPillIncorrect)]}>
                      <Text style={[styles.qNumberText, hasObjectiveResult && (isCorrect ? styles.qTextCorrect : styles.qTextIncorrect)]}>
                        Q{qIdx + 1}
                      </Text>
                    </View>
                    <View style={styles.reviewStatusTag}>
                      <Ionicons
                        name={hasObjectiveResult ? (isCorrect ? 'checkmark-circle' : 'close-circle') : 'time-outline'}
                        size={14}
                        color={hasObjectiveResult ? (isCorrect ? COLORS.emerald700 : COLORS.danger) : COLORS.warning}
                      />
                      <Text
                        style={[
                          styles.reviewStatusText,
                          { color: hasObjectiveResult ? (isCorrect ? COLORS.emerald700 : COLORS.danger) : COLORS.warning },
                        ]}>
                        {hasObjectiveResult ? (isCorrect ? 'Correct' : 'Incorrect') : 'Trainer review'}
                      </Text>
                    </View>
                  </View>

                  <Text style={styles.reviewQuestionText}>{response.question}</Text>

                  {response.question_type === 'essay' ? (
                    <Text style={styles.reviewEssayResponse}>{response.response}</Text>
                  ) : (
                    <View style={styles.reviewChoicesList}>
                      {response.options.map((choice, cIdx) => {
                        const isUserSelected = response.selected_index === cIdx;
                        const isTargetCorrect = quizResult.passed && response.correct_answer === choice;

                        let itemStyle = styles.reviewChoiceItem;
                        let textStyle = styles.reviewChoiceText;

                        if (isTargetCorrect) {
                          itemStyle = styles.reviewChoiceCorrect;
                          textStyle = styles.reviewChoiceTextCorrect;
                        } else if (isUserSelected && !isCorrect) {
                          itemStyle = styles.reviewChoiceWrong;
                          textStyle = styles.reviewChoiceTextWrong;
                        }

                        return (
                          <View key={cIdx} style={itemStyle}>
                            <View style={styles.choiceBullet}>
                              <Text style={styles.choiceLetter}>{String.fromCharCode(65 + cIdx)}</Text>
                            </View>
                            <Text style={textStyle}>{choice}</Text>
                            {isTargetCorrect && (
                              <Ionicons name="checkmark-circle" size={16} color={COLORS.emerald700} style={{ marginLeft: 'auto' }} />
                            )}
                            {isUserSelected && !isCorrect && (
                              <Ionicons name="close-circle" size={16} color={COLORS.danger} style={{ marginLeft: 'auto' }} />
                            )}
                          </View>
                        );
                      })}
                    </View>
                  )}
                </View>
              );
            })}
          </View>
        )}

        <View style={{ height: 40 }} />
      </ScrollView>
    );
  }

  // If Active Quiz Mode
  if (quizMode && questions.length > 0) {
    const currentQ = questions[currentQuestionIndex];
    const choices = currentQ.choices || currentQ.options || [];
    const currentAnswer = selectedAnswers[currentQ.id];
    const currentAnswered = typeof currentAnswer === 'number' || (typeof currentAnswer === 'string' && currentAnswer.trim().length > 0);
    const answeredCount = questions.filter((question) => {
      const response = selectedAnswers[question.id];
      return typeof response === 'number' || (typeof response === 'string' && response.trim().length > 0);
    }).length;

    return (
      <View style={styles.container}>
        <ScrollView contentContainerStyle={styles.scrollContent} showsVerticalScrollIndicator={false}>
          {/* Progress Header */}
          <View style={styles.quizHeader}>
            <View style={styles.quizHeaderTop}>
              <Text style={styles.quizProgressText}>
                Question {currentQuestionIndex + 1} of {questions.length}
              </Text>
              <Text style={styles.answeredCountText}>
                {answeredCount}/{questions.length} Answered
              </Text>
            </View>
            <View style={styles.progressBarBg}>
              <View
                style={[
                  styles.progressBarFill,
                  { width: `${((currentQuestionIndex + 1) / questions.length) * 100}%` },
                ]}
              />
            </View>
          </View>

          {/* Question Card */}
          <View style={styles.questionCard}>
            <View style={styles.qBadgeRow}>
              <View style={styles.qNumBadge}>
                <Text style={styles.qNumBadgeText}>QUESTION {currentQuestionIndex + 1}</Text>
              </View>
              <Text style={styles.passingNote}>Passing: {training.passing_score ?? 80}%</Text>
            </View>

            <Text style={styles.questionText}>{currentQ.question}</Text>

            {currentQ.image_url ? (
              <Image source={{ uri: currentQ.image_url }} style={{ width: '100%', height: 220, marginBottom: SPACING.md }} resizeMode="contain" />
            ) : null}

            {currentQ.question_type === 'essay' ? (
              <TextInput
                style={styles.essayInput}
                value={typeof currentAnswer === 'string' ? currentAnswer : ''}
                onChangeText={(response) => handleEssayChange(currentQ.id, response)}
                placeholder="Write your answer (up to 5,000 characters)"
                placeholderTextColor={COLORS.slate400}
                multiline
                maxLength={5000}
                textAlignVertical="top"
              />
            ) : (
              <View style={styles.choicesList}>
                {choices.map((choice, cIndex) => {
                  const isSelected = currentAnswer === cIndex;
                  return (
                    <TouchableOpacity
                      key={cIndex}
                      activeOpacity={0.85}
                      style={[styles.choiceItem, isSelected && styles.choiceItemSelected]}
                      onPress={() => handleSelectOption(currentQ.id, cIndex)}>
                      <View style={[styles.choiceBullet, isSelected && styles.choiceBulletSelected]}>
                        <Text style={[styles.choiceLetter, isSelected && styles.choiceLetterSelected]}>
                          {String.fromCharCode(65 + cIndex)}
                        </Text>
                      </View>
                      <Text style={[styles.choiceText, isSelected && styles.choiceTextSelected]}>
                        {choice}
                      </Text>
                    </TouchableOpacity>
                  );
                })}
              </View>
            )}
          </View>

          {/* Navigation Controls */}
          <View style={styles.quizNavRow}>
            {currentQuestionIndex > 0 ? (
              <TouchableOpacity style={styles.navBtnPrev} activeOpacity={0.85} onPress={handlePrev}>
                <Ionicons name="arrow-back" size={16} color={COLORS.navy} />
                <Text style={styles.navBtnPrevText}>Previous</Text>
              </TouchableOpacity>
            ) : (
              <TouchableOpacity
                style={styles.cancelQuizBtn}
                activeOpacity={0.85}
                onPress={() => {
                  Alert.alert('Exit Assessment', 'Are you sure you want to exit? Your progress will not be saved.', [
                    { text: 'Cancel', style: 'cancel' },
                    { text: 'Exit', onPress: () => setQuizMode(false) },
                  ]);
                }}>
                <Ionicons name="close" size={16} color={COLORS.slate500} />
                <Text style={styles.cancelQuizBtnText}>Exit</Text>
              </TouchableOpacity>
            )}

            {currentQuestionIndex < questions.length - 1 ? (
              <TouchableOpacity
                style={[
                  styles.navBtnNext,
                  !currentAnswered && { opacity: 0.5 },
                ]}
                activeOpacity={0.88}
                disabled={!currentAnswered}
                onPress={handleNext}>
                <Text style={styles.navBtnNextText}>Next</Text>
                <Ionicons name="arrow-forward" size={16} color={COLORS.white} />
              </TouchableOpacity>
            ) : (
              <TouchableOpacity
                style={[styles.navBtnSubmit, submittingQuiz && { opacity: 0.7 }]}
                activeOpacity={0.88}
                disabled={submittingQuiz || !currentAnswered}
                onPress={handleSubmitQuiz}>
                {submittingQuiz ? (
                  <ActivityIndicator color={COLORS.white} size="small" />
                ) : (
                  <>
                    <Text style={styles.navBtnSubmitText}>Submit Assessment</Text>
                    <Ionicons name="checkmark-circle" size={16} color={COLORS.white} />
                  </>
                )}
              </TouchableOpacity>
            )}
          </View>
        </ScrollView>
      </View>
    );
  }

  // Course Overview Screen
  return (
    <View style={styles.container}>
      <ScrollView contentContainerStyle={styles.scrollContent} showsVerticalScrollIndicator={false}>
        {/* Course Header Banner */}
        <View style={styles.courseHeader}>
          <View style={styles.badgeRow}>
            <View style={styles.badge}>
              <Text style={styles.badgeText}>{training.trainingType || training.training_type || 'Online'}</Text>
            </View>
            <View style={[styles.badge, styles.dmdpBadge]}>
              <Ionicons name="shield-checkmark" size={12} color={COLORS.white} style={{ marginRight: 3 }} />
              <Text style={styles.dmdpBadgeText}>DMDP Verified</Text>
            </View>
          </View>
          <Text style={styles.courseTitle}>{training.title}</Text>
          <Text style={styles.courseMeta}>
            Training dates: {training.training_start_date && training.training_end_date
              ? `${training.training_start_date} - ${training.training_end_date}`
              : `${training.durationMonths || training.duration_months || 1} Month(s)`}
            {' • '}Capacity: {training.trainee_capacity ?? 'Unlimited'}
            {' • '}Passing Score: {training.passing_score ?? 80}%
          </Text>
        </View>

        {/* Modules / Topics */}
        <View style={styles.section}>
          <View style={styles.sectionHeaderRow}>
            <Text style={styles.sectionTitle}>Course Syllabus & Topics</Text>
            <Text style={styles.sectionSubtitle}>
              {training.topics?.length || 0} {training.topics?.length === 1 ? 'module' : 'modules'}
            </Text>
          </View>

          {training.topics && training.topics.length > 0 ? (
            training.topics.map((topic, index) => {
              const video = topic.videoUrl || topic.video_url;
              return (
                <View key={topic.id || index} style={styles.topicCard}>
                  <View style={styles.topicMainRow}>
                    <View style={styles.topicNumber}>
                      <Text style={styles.topicNumberText}>{index + 1}</Text>
                    </View>
                    <View style={{ flex: 1 }}>
                      <Text style={styles.topicTitle}>{topic.title}</Text>
                      {video ? (
                        <View style={styles.videoBadge}>
                          <Ionicons name="videocam" size={12} color={COLORS.emerald700} />
                          <Text style={styles.videoBadgeText}>DMDP Lecture Video</Text>
                        </View>
                      ) : (
                        <Text style={styles.textOnlyBadge}>Reading & Competency Module</Text>
                      )}
                    </View>
                  </View>

                  {/* Single Direct Watch Video Button (No redundant duplicates) */}
                  {video ? (
                    <TouchableOpacity
                      style={styles.watchVideoBtn}
                      activeOpacity={0.85}
                      onPress={() => handleWatchVideo(video)}>
                      <Ionicons name="play-circle" size={18} color={COLORS.white} />
                      <Text style={styles.watchVideoBtnText}>Watch Lecture Video</Text>
                    </TouchableOpacity>
                  ) : null}
                </View>
              );
            })
          ) : (
            <Text style={styles.emptyTopicText}>Full syllabus will be unlocked upon session start.</Text>
          )}
        </View>

        {/* Assessment Card */}
        <View style={styles.assessmentCard}>
          <View style={styles.assessmentIconBox}>
            <Ionicons
              name={
                training.certificate_issued || training.is_completed
                  ? 'shield-checkmark'
                  : training.passed
                    ? 'checkmark-circle'
                    : training.review_status === 'pending'
                      ? 'time-outline'
                      : 'ribbon-outline'
              }
              size={32}
              color={COLORS.primary}
            />
          </View>
          <Text style={styles.assessmentTitle}>Competency Assessment & Quiz</Text>
          <Text style={styles.assessmentDesc}>
            {training.certificate_issued || training.is_completed
              ? 'You have completed this course and received your official DMDP digital certificate.'
              : training.passed
                ? 'You already passed this assessment. Return to the DMDP for your practical demo before your trainer issues your certificate.'
                : training.review_status === 'pending'
                  ? 'Your assessment submission is awaiting trainer review. You will be notified once graded.'
                  : !training.is_enrolled
                    ? 'Enroll in this course first to unlock the competency assessment and earn a DMDP verified certificate.'
                    : `Study the course topics and video lectures, then test your comprehension to receive a DMDP verified digital certificate.${questions.length > 0 ? ` (${questions.length} questions available)` : ''}`}
          </Text>

          {training.certificate_issued || training.is_completed ? (
            <TouchableOpacity
              style={styles.startQuizBtn}
              activeOpacity={0.88}
              onPress={() => router.push('/profile/vault')}>
              <Ionicons name="folder-open-outline" size={16} color={COLORS.white} />
              <Text style={styles.startQuizBtnText}>View Certificate in Vault</Text>
            </TouchableOpacity>
          ) : training.passed || training.review_status === 'pending' ? (
            <View style={styles.assessmentStatusPill}>
              <Ionicons
                name={training.passed ? 'checkmark-circle' : 'time-outline'}
                size={16}
                color={training.passed ? COLORS.emerald700 : COLORS.warning}
              />
              <Text
                style={[
                  styles.assessmentStatusPillText,
                  { color: training.passed ? COLORS.emerald700 : COLORS.amberDark },
                ]}>
                {training.passed ? 'Passed — Awaiting Practical Demo' : 'Awaiting Trainer Review'}
              </Text>
            </View>
          ) : !training.is_enrolled ? (
            <TouchableOpacity
              style={[styles.startQuizBtn, enrolling && { opacity: 0.7 }]}
              activeOpacity={0.88}
              disabled={enrolling}
              onPress={handleEnroll}>
              {enrolling ? (
                <ActivityIndicator color={COLORS.white} size="small" />
              ) : (
                <>
                  <Ionicons name="school" size={16} color={COLORS.white} />
                  <Text style={styles.startQuizBtnText}>Enroll in Course</Text>
                </>
              )}
            </TouchableOpacity>
          ) : (
            <TouchableOpacity
              style={styles.startQuizBtn}
              activeOpacity={0.88}
              onPress={() => {
                if (questions.length === 0) {
                  Alert.alert('Notice', 'No quiz questions currently available for this module.');
                } else {
                  setQuizMode(true);
                }
              }}>
              <Text style={styles.startQuizBtnText}>
                {training.review_status === 'needs_retake' ? 'Retake Competency Quiz' : 'Start Competency Quiz'}
              </Text>
              <Ionicons name="play" size={16} color={COLORS.white} />
            </TouchableOpacity>
          )}
        </View>

        <View style={{ height: 40 }} />
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: COLORS.background,
  },
  scrollContent: {
    padding: SPACING.lg,
    gap: SPACING.md,
  },
  centerContainer: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    padding: SPACING.xl,
    backgroundColor: COLORS.background,
  },
  loadingText: {
    fontSize: 14,
    color: COLORS.slate500,
    marginTop: 12,
  },
  emptyIconCircle: {
    width: 64,
    height: 64,
    borderRadius: 32,
    backgroundColor: COLORS.dangerBg,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 12,
  },
  emptyTitle: {
    fontSize: 18,
    fontWeight: '800',
    color: COLORS.navy,
  },
  backBtn: {
    marginTop: SPACING.md,
    backgroundColor: COLORS.primary,
    paddingHorizontal: 20,
    paddingVertical: 10,
    borderRadius: BORDER_RADIUS.md,
  },
  backBtnText: {
    color: COLORS.white,
    fontWeight: '700',
    fontSize: 14,
  },
  courseHeader: {
    backgroundColor: COLORS.navy,
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.xl,
    borderWidth: 1.5,
    borderColor: COLORS.emerald600,
    ...SHADOWS.md,
  },
  badgeRow: {
    flexDirection: 'row',
    gap: SPACING.sm,
    marginBottom: SPACING.sm,
  },
  badge: {
    backgroundColor: 'rgba(255,255,255,0.15)',
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: BORDER_RADIUS.sm,
  },
  badgeText: {
    fontSize: 11,
    color: COLORS.white,
    fontWeight: '700',
  },
  dmdpBadge: {
    backgroundColor: COLORS.primary,
    flexDirection: 'row',
    alignItems: 'center',
  },
  dmdpBadgeText: {
    fontSize: 11,
    color: COLORS.white,
    fontWeight: '700',
  },
  courseTitle: {
    fontSize: 20,
    fontWeight: '800',
    color: COLORS.white,
    marginTop: 4,
    letterSpacing: -0.3,
  },
  courseMeta: {
    fontSize: 12,
    color: COLORS.slate300,
    marginTop: 6,
  },
  section: {
    marginTop: SPACING.sm,
  },
  sectionHeaderRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: SPACING.sm,
  },
  sectionTitle: {
    fontSize: 16,
    fontWeight: '800',
    color: COLORS.navy,
  },
  sectionSubtitle: {
    fontSize: 12,
    color: COLORS.slate500,
    fontWeight: '600',
  },
  topicCard: {
    backgroundColor: COLORS.white,
    borderRadius: BORDER_RADIUS.lg,
    padding: SPACING.md,
    marginBottom: SPACING.sm,
    borderWidth: 1,
    borderColor: COLORS.slate200,
    ...SHADOWS.sm,
  },
  topicMainRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
  },
  topicNumber: {
    width: 32,
    height: 32,
    borderRadius: 16,
    backgroundColor: COLORS.primaryUltraLight,
    alignItems: 'center',
    justifyContent: 'center',
  },
  topicNumberText: {
    fontSize: 13,
    fontWeight: '800',
    color: COLORS.primary,
  },
  topicTitle: {
    fontSize: 14,
    fontWeight: '700',
    color: COLORS.slate900,
  },
  videoBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: 4,
  },
  videoBadgeText: {
    fontSize: 11,
    color: COLORS.emerald700,
    fontWeight: '700',
  },
  textOnlyBadge: {
    fontSize: 11,
    color: COLORS.slate400,
    marginTop: 4,
  },
  watchVideoBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
    backgroundColor: COLORS.navy,
    borderRadius: BORDER_RADIUS.md,
    paddingVertical: 10,
    marginTop: SPACING.sm,
  },
  watchVideoBtnText: {
    fontSize: 13,
    fontWeight: '700',
    color: COLORS.white,
  },
  emptyTopicText: {
    fontSize: 13,
    color: COLORS.slate400,
    fontStyle: 'italic',
    paddingVertical: SPACING.md,
  },
  assessmentCard: {
    backgroundColor: COLORS.white,
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.xl,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: COLORS.slate200,
    marginTop: SPACING.sm,
    ...SHADOWS.md,
  },
  assessmentIconBox: {
    width: 60,
    height: 60,
    borderRadius: 30,
    backgroundColor: COLORS.primaryUltraLight,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: SPACING.md,
  },
  assessmentTitle: {
    fontSize: 17,
    fontWeight: '800',
    color: COLORS.navy,
    textAlign: 'center',
  },
  assessmentDesc: {
    fontSize: 13,
    color: COLORS.slate600,
    textAlign: 'center',
    marginTop: 6,
    lineHeight: 18,
    marginBottom: SPACING.lg,
  },
  startQuizBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    backgroundColor: COLORS.primary,
    paddingVertical: 14,
    paddingHorizontal: 24,
    borderRadius: BORDER_RADIUS.lg,
    width: '100%',
    ...SHADOWS.sm,
  },
  startQuizBtnText: {
    fontSize: 15,
    fontWeight: '800',
    color: COLORS.white,
  },
  assessmentStatusPill: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    backgroundColor: COLORS.surfaceSubtle,
    paddingVertical: 12,
    paddingHorizontal: 16,
    borderRadius: BORDER_RADIUS.lg,
    borderWidth: 1,
    borderColor: COLORS.border,
    width: '100%',
  },
  assessmentStatusPillText: {
    fontSize: 13,
    fontWeight: '700',
  },

  // Quiz Mode Styles
  quizHeader: {
    marginBottom: SPACING.md,
  },
  quizHeaderTop: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 6,
  },
  quizProgressText: {
    fontSize: 13,
    fontWeight: '800',
    color: COLORS.navy,
  },
  answeredCountText: {
    fontSize: 12,
    fontWeight: '700',
    color: COLORS.slate500,
  },
  progressBarBg: {
    height: 6,
    backgroundColor: COLORS.slate200,
    borderRadius: 3,
    overflow: 'hidden',
  },
  progressBarFill: {
    height: '100%',
    backgroundColor: COLORS.primary,
    borderRadius: 3,
  },
  questionCard: {
    backgroundColor: COLORS.white,
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.lg,
    borderWidth: 1,
    borderColor: COLORS.slate200,
    ...SHADOWS.md,
  },
  qBadgeRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: SPACING.md,
  },
  qNumBadge: {
    backgroundColor: COLORS.primaryUltraLight,
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: BORDER_RADIUS.full,
  },
  qNumBadgeText: {
    fontSize: 11,
    fontWeight: '800',
    color: COLORS.primaryDark,
  },
  passingNote: {
    fontSize: 11,
    color: COLORS.slate400,
    fontWeight: '600',
  },
  questionText: {
    fontSize: 16,
    fontWeight: '700',
    color: COLORS.slate900,
    lineHeight: 22,
    marginBottom: SPACING.lg,
  },
  choicesList: {
    gap: 10,
  },
  essayInput: {
    minHeight: 160,
    borderWidth: 1,
    borderColor: COLORS.border,
    borderRadius: BORDER_RADIUS.lg,
    padding: SPACING.md,
    backgroundColor: COLORS.white,
    color: COLORS.navy,
    fontSize: 14,
    lineHeight: 21,
  },
  choiceItem: {
    flexDirection: 'row',
    alignItems: 'center',
    padding: 12,
    borderRadius: BORDER_RADIUS.lg,
    backgroundColor: COLORS.slate50,
    borderWidth: 1.5,
    borderColor: COLORS.slate200,
    gap: 12,
  },
  choiceItemSelected: {
    backgroundColor: COLORS.primaryUltraLight,
    borderColor: COLORS.primary,
  },
  choiceBullet: {
    width: 28,
    height: 28,
    borderRadius: 14,
    backgroundColor: COLORS.slate200,
    alignItems: 'center',
    justifyContent: 'center',
  },
  choiceBulletSelected: {
    backgroundColor: COLORS.primary,
  },
  choiceLetter: {
    fontSize: 12,
    fontWeight: '800',
    color: COLORS.slate700,
  },
  choiceLetterSelected: {
    color: COLORS.white,
  },
  choiceText: {
    flex: 1,
    fontSize: 14,
    color: COLORS.slate800,
    fontWeight: '500',
  },
  choiceTextSelected: {
    color: COLORS.primaryDark,
    fontWeight: '700',
  },
  quizNavRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
    marginTop: SPACING.md,
  },
  cancelQuizBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    paddingHorizontal: 14,
    paddingVertical: 10,
  },
  cancelQuizBtnText: {
    fontSize: 13,
    color: COLORS.slate500,
    fontWeight: '600',
  },
  navBtnPrev: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 16,
    paddingVertical: 12,
    borderRadius: BORDER_RADIUS.md,
    backgroundColor: COLORS.slate100,
  },
  navBtnPrevText: {
    fontSize: 13,
    fontWeight: '700',
    color: COLORS.navy,
  },
  navBtnNext: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 20,
    paddingVertical: 12,
    borderRadius: BORDER_RADIUS.md,
    backgroundColor: COLORS.navy,
  },
  navBtnNextText: {
    fontSize: 13,
    fontWeight: '700',
    color: COLORS.white,
  },
  navBtnSubmit: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 20,
    paddingVertical: 12,
    borderRadius: BORDER_RADIUS.md,
    backgroundColor: COLORS.primary,
  },
  navBtnSubmitText: {
    fontSize: 13,
    fontWeight: '800',
    color: COLORS.white,
  },

  // Quiz Result Styles
  resultCard: {
    backgroundColor: COLORS.white,
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.xl,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: COLORS.slate200,
    ...SHADOWS.md,
  },
  resultIconBox: {
    width: 88,
    height: 88,
    borderRadius: 44,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: SPACING.md,
  },
  resultTitle: {
    fontSize: 18,
    fontWeight: '800',
    color: COLORS.navy,
    textAlign: 'center',
  },
  scoreBadge: {
    backgroundColor: COLORS.slate100,
    paddingHorizontal: 14,
    paddingVertical: 6,
    borderRadius: BORDER_RADIUS.full,
    marginVertical: 10,
  },
  resultScore: {
    fontSize: 15,
    fontWeight: '800',
    color: COLORS.navy,
  },
  resultDesc: {
    fontSize: 13,
    color: COLORS.slate600,
    textAlign: 'center',
    lineHeight: 18,
    marginBottom: SPACING.md,
  },
  certificateBanner: {
    backgroundColor: COLORS.emerald50,
    borderRadius: BORDER_RADIUS.lg,
    padding: SPACING.md,
    width: '100%',
    alignItems: 'center',
    borderWidth: 1,
    borderColor: COLORS.emerald200,
    marginBottom: SPACING.md,
  },
  certBadgeHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  certBadgeHeaderText: {
    fontSize: 11,
    fontWeight: '800',
    color: COLORS.emerald800,
    letterSpacing: 0.5,
  },
  certBadgeNo: {
    fontSize: 16,
    fontWeight: '900',
    color: COLORS.navy,
    marginTop: 4,
  },
  certBadgeCourse: {
    fontSize: 12,
    fontWeight: '700',
    color: COLORS.slate700,
    marginTop: 2,
    textAlign: 'center',
  },
  certBadgeSub: {
    fontSize: 11,
    color: COLORS.slate500,
    marginTop: 4,
    textAlign: 'center',
  },
  viewVaultBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    backgroundColor: COLORS.primary,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: BORDER_RADIUS.md,
    marginTop: 10,
  },
  viewVaultBtnText: {
    fontSize: 12,
    fontWeight: '700',
    color: COLORS.white,
  },
  resultActionRow: {
    width: '100%',
    gap: 10,
    marginTop: 6,
  },
  toggleReviewBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
    backgroundColor: COLORS.slate100,
    paddingVertical: 12,
    borderRadius: BORDER_RADIUS.md,
  },
  toggleReviewBtnText: {
    fontSize: 13,
    fontWeight: '700',
    color: COLORS.navy,
  },
  retakeBtn: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
    backgroundColor: COLORS.navy,
    paddingVertical: 12,
    borderRadius: BORDER_RADIUS.md,
  },
  retakeBtnText: {
    fontSize: 13,
    fontWeight: '700',
    color: COLORS.white,
  },
  doneBtn: {
    paddingVertical: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  doneBtnText: {
    fontSize: 13,
    fontWeight: '700',
    color: COLORS.slate500,
  },

  // Review Breakdown Styles
  reviewSection: {
    marginTop: SPACING.md,
  },
  reviewSectionTitle: {
    fontSize: 16,
    fontWeight: '800',
    color: COLORS.navy,
  },
  reviewSectionSub: {
    fontSize: 12,
    color: COLORS.slate500,
    marginBottom: SPACING.md,
  },
  reviewCard: {
    backgroundColor: COLORS.white,
    borderRadius: BORDER_RADIUS.lg,
    padding: SPACING.md,
    marginBottom: SPACING.md,
    borderWidth: 1.5,
    ...SHADOWS.sm,
  },
  reviewCardCorrect: {
    borderColor: COLORS.emerald200,
  },
  reviewCardIncorrect: {
    borderColor: '#FECDD3',
  },
  reviewCardHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 8,
  },
  qNumberPill: {
    paddingHorizontal: 8,
    paddingVertical: 2,
    borderRadius: BORDER_RADIUS.sm,
  },
  qPillCorrect: {
    backgroundColor: COLORS.emerald50,
  },
  qPillIncorrect: {
    backgroundColor: COLORS.dangerBg,
  },
  qNumberText: {
    fontSize: 11,
    fontWeight: '800',
  },
  qTextCorrect: {
    color: COLORS.emerald800,
  },
  qTextIncorrect: {
    color: COLORS.danger,
  },
  reviewStatusTag: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  reviewStatusText: {
    fontSize: 11,
    fontWeight: '700',
  },
  reviewQuestionText: {
    fontSize: 14,
    fontWeight: '700',
    color: COLORS.slate900,
    lineHeight: 20,
    marginBottom: 10,
  },
  reviewChoicesList: {
    gap: 6,
  },
  reviewEssayResponse: {
    borderRadius: BORDER_RADIUS.md,
    padding: SPACING.md,
    backgroundColor: COLORS.surfaceSubtle,
    color: COLORS.navy,
    fontSize: 13,
    lineHeight: 19,
  },
  reviewChoiceItem: {
    flexDirection: 'row',
    alignItems: 'center',
    padding: 8,
    borderRadius: BORDER_RADIUS.sm,
    backgroundColor: COLORS.slate50,
    borderWidth: 1,
    borderColor: COLORS.slate200,
    gap: 8,
  },
  reviewChoiceCorrect: {
    flexDirection: 'row',
    alignItems: 'center',
    padding: 8,
    borderRadius: BORDER_RADIUS.sm,
    backgroundColor: COLORS.emerald50,
    borderWidth: 1,
    borderColor: COLORS.emerald300,
    gap: 8,
  },
  reviewChoiceWrong: {
    flexDirection: 'row',
    alignItems: 'center',
    padding: 8,
    borderRadius: BORDER_RADIUS.sm,
    backgroundColor: COLORS.dangerBg,
    borderWidth: 1,
    borderColor: '#FCA5A5',
    gap: 8,
  },
  reviewChoiceText: {
    flex: 1,
    fontSize: 12,
    color: COLORS.slate700,
  },
  reviewChoiceTextCorrect: {
    flex: 1,
    fontSize: 12,
    fontWeight: '700',
    color: COLORS.emerald800,
  },
  reviewChoiceTextWrong: {
    flex: 1,
    fontSize: 12,
    fontWeight: '700',
    color: COLORS.danger,
  },
});
